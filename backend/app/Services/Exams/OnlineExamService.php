<?php

declare(strict_types=1);

namespace App\Services\Exams;

use App\Enums\QuestionKind;
use App\Exceptions\ConflictException;
use App\Models\Attachment;
use App\Models\Exam;
use App\Models\ExamAnswer;
use App\Models\ExamAttempt;
use App\Models\ExamQuestion;
use App\Models\ExamQuestionOption;
use App\Models\Group;
use App\Models\Student;
use App\Models\User;
use App\Services\Access\AccessScope;
use App\Services\Files\AttachmentStore;
use App\Services\Groups\GroupRoster;
use App\Services\Groups\RosterEntry;
use App\Services\Notifications\Notifier;
use App\Support\Keyset;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Online exams: the question set, one attempt per student inside the exam window and its duration, answers saved as
 * the student goes, uploaded answer sheets, handing in, and grading what cannot be scored automatically.
 */
final class OnlineExamService
{
    public function __construct(
        private readonly AttemptFinalizer $finalizer,
        private readonly AttachmentStore $attachments,
        private readonly GroupRoster $roster,
        private readonly AccessScope $scope,
        private readonly Notifier $notifier,
    ) {}

    /**
     * @return Collection<int, ExamQuestion>
     */
    public function questions(Exam $exam): Collection
    {
        return $exam->questions()->with('options')->get();
    }

    /**
     * Replace the whole question set. Allowed until the first student starts; the exam maximum becomes the sum of the
     * points.
     *
     * @param  list<array{kind: string, body: string, points: string|int|float, options?: list<array{body: string, is_correct?: bool}>}>  $questions
     * @return Collection<int, ExamQuestion>
     */
    public function replaceQuestions(Exam $exam, array $questions): Collection
    {
        $this->assertOnline($exam);
        DB::transaction(function () use ($exam, $questions): void {
            $locked = Exam::query()->lockForUpdate()->findOrFail($exam->id);
            if ($locked->attempts()->exists()) {
                throw new ConflictException('The questions cannot change once a student started the exam.', 'exam_has_attempts', ['exam_id' => $locked->id]);
            }
            ExamQuestion::query()->where('exam_id', $locked->id)->delete();
            $total = 0.0;
            foreach (array_values($questions) as $index => $input) {
                $question = ExamQuestion::query()->create([
                    'exam_id' => $locked->id,
                    'position' => $index + 1,
                    'kind' => $input['kind'],
                    'body' => $input['body'],
                    'points' => number_format((float) $input['points'], 2, '.', ''),
                ]);
                $total += (float) $question->points;
                if (QuestionKind::from($input['kind']) !== QuestionKind::Text) {
                    foreach (array_values($input['options'] ?? []) as $position => $option) {
                        ExamQuestionOption::query()->create([
                            'question_id' => $question->id,
                            'position' => $position + 1,
                            'body' => $option['body'],
                            'is_correct' => (bool) ($option['is_correct'] ?? false),
                        ]);
                    }
                }
            }
            if ($questions !== []) {
                $locked->max_score = number_format($total, 2, '.', '');
                $locked->save();
            }
        });

        return $this->questions($exam);
    }

    /**
     * Start the student's attempt, or return the one already running. The deadline is the duration from now, but
     * never after the exam closes.
     *
     * @return array{0: ExamAttempt, 1: bool} the attempt and whether it was created now
     */
    public function start(Exam $exam, Student $student): array
    {
        $this->assertOnline($exam);
        $this->finalizer->finalizeExpired(null, $student->id);
        $context = ['exam_id' => $exam->id, 'student_id' => $student->id];

        return DB::transaction(function () use ($exam, $student, $context): array {
            $locked = Exam::query()->lockForUpdate()->findOrFail($exam->id);
            $existing = $locked->attempts()->where('student_id', $student->id)->first();
            if ($existing !== null) {
                if ($existing->isSubmitted()) {
                    throw new ConflictException('This exam was already handed in.', 'attempt_already_submitted', $context);
                }

                return [$existing, false];
            }
            $now = CarbonImmutable::now();
            if (! $locked->isOpenAt($now)) {
                throw new ConflictException('The exam is not open now.', 'exam_not_open', $context);
            }
            if (! $locked->questions()->exists() && ! $locked->attachments()->exists()) {
                throw new ConflictException('The exam has no questions and no exam paper yet.', 'exam_not_ready', $context);
            }
            $deadline = $now->addMinutes((int) $locked->duration_minutes);
            $attempt = ExamAttempt::query()->create([
                'exam_id' => $locked->id,
                'student_id' => $student->id,
                'started_at' => $now,
                'deadline_at' => $deadline->greaterThan($locked->closes_at) ? $locked->closes_at : $deadline,
                // Each student gets their own order, the same on every load.
                'shuffle_seed' => $locked->shuffle_questions || $locked->shuffle_options ? random_int(1, 2_000_000_000) : null,
            ]);

            return [$attempt, true];
        });
    }

    public function attemptOf(Exam $exam, int $studentId): ?ExamAttempt
    {
        $this->finalizer->finalizeExpired(null, $studentId);
        $attempt = $exam->attempts()->where('student_id', $studentId)->first();

        return $attempt === null ? null : $this->detail($attempt);
    }

    /**
     * Save some answers of a running attempt (each replaces the earlier answer to that question).
     *
     * @param  list<array{question_id: int, option_ids?: list<int>, text?: string|null}>  $answers
     */
    public function saveAnswers(ExamAttempt $attempt, array $answers): ExamAttempt
    {
        $this->finalizer->finalizeExpired(null, $attempt->student_id);
        DB::transaction(function () use ($attempt, $answers): void {
            $locked = $this->lockOpen($attempt);
            $questions = ExamQuestion::query()->with('options')->where('exam_id', $locked->exam_id)->get()->keyBy('id');
            foreach ($answers as $index => $input) {
                $question = $questions->get((int) $input['question_id']);
                if ($question === null) {
                    throw ValidationException::withMessages(["answers.$index.question_id" => 'This question is not part of the exam.']);
                }
                $optionIds = array_values(array_unique(array_map('intval', $input['option_ids'] ?? [])));
                $valid = $question->options->pluck('id')->map(static fn ($id): int => (int) $id)->all();
                if (array_diff($optionIds, $valid) !== []) {
                    throw ValidationException::withMessages(["answers.$index.option_ids" => 'Choose among the options of this question.']);
                }
                if ($question->kind === QuestionKind::Single && count($optionIds) > 1) {
                    throw ValidationException::withMessages(["answers.$index.option_ids" => 'This question takes one answer.']);
                }
                ExamAnswer::query()->updateOrCreate(
                    ['attempt_id' => $locked->id, 'question_id' => $question->id],
                    $question->kind === QuestionKind::Text
                        ? ['text_answer' => $input['text'] ?? null, 'selected_option_ids' => []]
                        : ['selected_option_ids' => $optionIds, 'text_answer' => null],
                );
            }
        });

        return $this->detail($attempt);
    }

    /**
     * Upload answer sheets (photos or files of a written exam) to a running attempt.
     *
     * @param  list<UploadedFile>  $uploads
     */
    public function addFiles(ExamAttempt $attempt, User $uploader, array $uploads): ExamAttempt
    {
        $written = $this->attachments->write($uploads, config('institute.uploads.exams.directory').'/'.$attempt->exam()->value('group_id').'/attempts');
        try {
            DB::transaction(function () use ($attempt, $uploader, $written): void {
                $locked = $this->lockOpen($attempt);
                $this->attachments->assertCapacity($locked->attachments()->count(), count($written));
                $this->attachments->attach($written, ['attempt_id' => $locked->id], $uploader->id);
            });
        } catch (Throwable $exception) {
            $this->attachments->discard($written);

            throw $exception;
        }

        return $this->detail($attempt);
    }

    public function removeFile(Attachment $attachment): void
    {
        $paths = DB::transaction(function () use ($attachment): array {
            $this->lockOpen(ExamAttempt::query()->findOrFail($attachment->attempt_id));

            return $this->attachments->detach(collect([$attachment]));
        });
        $this->attachments->removeFiles($paths);
    }

    /**
     * Hand the attempt in now.
     */
    public function submit(ExamAttempt $attempt): ExamAttempt
    {
        if ($attempt->isSubmitted()) {
            throw new ConflictException('This exam was already handed in.', 'attempt_already_submitted', ['attempt_id' => $attempt->id]);
        }
        $this->finalizer->finish($attempt->id, CarbonImmutable::now());

        return $this->detail($attempt);
    }

    /**
     * Every student of the group with their attempt (or none).
     *
     * @return list<RosterEntry>
     */
    public function attempts(Exam $exam): array
    {
        $this->finalizer->finalizeExpired($exam->group_id);

        return $this->roster->build($exam->group, $exam->attempts()->get());
    }

    public function detail(ExamAttempt $attempt): ExamAttempt
    {
        return ExamAttempt::query()
            ->with(['exam.questions.options', 'exam.attachments', 'answers', 'attachments', 'student', 'grader:id,name'])
            ->findOrFail($attempt->id);
    }

    /**
     * Grade a handed-in attempt. With questions, the teacher gives points per question (overriding the automatic score
     * when needed) and every written answer must end up with points; without questions (an exam paper), the teacher
     * gives the score directly.
     *
     * @param  list<array{question_id: int, points: string|int|float, feedback?: string|null}>  $answers
     */
    public function grade(ExamAttempt $attempt, User $grader, array $answers, string|int|float|null $score, ?string $feedback): ExamAttempt
    {
        $graded = DB::transaction(function () use ($attempt, $grader, $answers, $score, $feedback): ExamAttempt {
            $locked = ExamAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
            if (! $locked->isSubmitted()) {
                throw new ConflictException('The student has not handed this exam in yet.', 'attempt_not_submitted', ['attempt_id' => $locked->id]);
            }
            $exam = Exam::query()->with('questions')->findOrFail($locked->exam_id);
            $questions = $exam->questions->keyBy('id');

            if ($questions->isEmpty()) {
                if ($score === null) {
                    throw ValidationException::withMessages(['score' => 'Give the score of this exam.']);
                }
                if ((float) $score > (float) $exam->max_score) {
                    throw new ConflictException("A mark cannot exceed the exam maximum of {$exam->max_score}.", 'mark_exceeds_maximum', ['attempt_id' => $locked->id]);
                }
                $locked->score = number_format((float) $score, 2, '.', '');
            } else {
                $existing = $locked->answers()->get()->keyBy('question_id');
                foreach ($answers as $index => $input) {
                    $question = $questions->get((int) $input['question_id']);
                    if ($question === null) {
                        throw ValidationException::withMessages(["answers.$index.question_id" => 'This question is not part of the exam.']);
                    }
                    if ((float) $input['points'] > (float) $question->points) {
                        throw ValidationException::withMessages(["answers.$index.points" => 'Give at most '.$question->points.' points for this question.']);
                    }
                    $answer = $existing->get($question->id) ?? new ExamAnswer(['attempt_id' => $locked->id, 'question_id' => $question->id]);
                    $answer->points = number_format((float) $input['points'], 2, '.', '');
                    if (array_key_exists('feedback', $input)) {
                        $answer->feedback = $input['feedback'];
                    }
                    $answer->save();
                    $existing->put($question->id, $answer);
                }
                $missing = $questions->keys()->diff($existing->filter(fn (ExamAnswer $answer): bool => $answer->points !== null)->keys());
                if ($missing->isNotEmpty()) {
                    throw new ConflictException('Every question needs points before the exam is graded.', 'grading_incomplete', ['attempt_id' => $locked->id]);
                }
                $locked->score = number_format($existing->sum(fn (ExamAnswer $answer): float => (float) $answer->points), 2, '.', '');
            }
            $locked->feedback = $feedback;
            $locked->graded_by = $grader->id;
            $locked->graded_at = CarbonImmutable::now();
            $locked->save();

            return $locked;
        });
        $exam = $graded->exam;
        if ($exam->resultsPublished()) {
            $this->notifier->examGraded($exam, [$graded->student_id], 'attempt:'.$graded->id.':'.$graded->graded_at?->getTimestamp());
        }

        return $this->detail($graded);
    }

    /**
     * One keyset page of handed-in, ungraded attempts in the groups the account runs, oldest first.
     *
     * @param  array{after_id: int|null, group_id: string|null}  $filters
     * @return Collection<int, ExamAttempt>
     */
    public function pendingFor(User $user, array $filters): Collection
    {
        $this->finalizer->finalizeExpired();
        $groups = $this->scope->managesAllGroups($user)
            ? Group::query()->select('id')
            : Group::query()->select('id')->where('teacher_id', $this->scope->teacherId($user) ?? 0);
        $query = ExamAttempt::query()
            ->whereNotNull('submitted_at')
            ->whereNull('graded_at')
            ->whereHas('exam', fn (Builder $exams) => $exams
                ->whereIn('group_id', $groups)
                ->when($filters['group_id'] !== null, fn (Builder $q) => $q->where('group_id', (int) $filters['group_id'])))
            ->with(['exam:id,group_id,title,max_score', 'exam.group:id,name', 'student']);
        Keyset::apply($query, $filters['after_id'], 'exam_attempts', ['submitted_at' => 'asc']);

        return $query->get();
    }

    private function lockOpen(ExamAttempt $attempt): ExamAttempt
    {
        $locked = ExamAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
        if ($locked->isSubmitted() || CarbonImmutable::now()->greaterThanOrEqualTo($locked->deadline_at)) {
            throw new ConflictException('The time for this exam is over.', 'attempt_closed', ['attempt_id' => $locked->id]);
        }

        return $locked;
    }

    private function assertOnline(Exam $exam): void
    {
        if (! $exam->isOnline()) {
            throw new ConflictException('This is an offline exam: record its marks instead.', 'exam_not_online', ['exam_id' => $exam->id]);
        }
    }
}
