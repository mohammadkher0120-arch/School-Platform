<?php

declare(strict_types=1);

namespace App\Services\Exams;

use App\Enums\ExamMode;
use App\Exceptions\ConflictException;
use App\Exceptions\CorrectionRequiredException;
use App\Exceptions\ResourceInUseException;
use App\Exceptions\StudentNotEnrolledException;
use App\Models\Attachment;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamMarkCorrection;
use App\Models\ExamQuestion;
use App\Models\Group;
use App\Models\User;
use App\Services\Access\AccessScope;
use App\Services\Files\AttachmentStore;
use App\Services\Groups\GroupRoster;
use App\Services\Groups\RosterEntry;
use App\Services\Notifications\Notifier;
use App\Support\InstituteClock;
use App\Support\Keyset;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Exams of a group. An offline exam collects marks (a recorded mark only changes through a correction with a
 * reason); an online exam is taken in the application (see OnlineExamService). Students see results only once the
 * teacher publishes them.
 */
final class ExamService
{
    public function __construct(
        private readonly GroupRoster $roster,
        private readonly Notifier $notifier,
        private readonly AttachmentStore $attachments,
        private readonly AttemptFinalizer $finalizer,
    ) {}

    /**
     * @return Collection<int, Exam>
     */
    public function list(Group $group, ?int $studentId): Collection
    {
        $this->finalizer->finalizeExpired($group->id);

        return $this->withViewerData($group->exams()->getQuery(), $studentId)
            ->orderByDesc('exam_date')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * One keyset page of the exams of every group the student attends, latest first.
     *
     * @return Collection<int, Exam>
     */
    public function forStudent(int $studentId, ?int $afterId): Collection
    {
        $query = Exam::query()
            ->whereHas('group.enrollments', fn (Builder $enrollments) => $enrollments
                ->where('student_id', $studentId)
                ->whereIn('status', AccessScope::accessStatuses()))
            ->with('group:id,name');
        $this->finalizer->finalizeExpired(null, $studentId);
        $this->withViewerData($query, $studentId);
        Keyset::apply($query, $afterId, 'exams', ['exam_date' => 'desc']);

        return $query->get();
    }

    public function show(Exam $exam, ?int $studentId): Exam
    {
        $this->finalizer->finalizeExpired($exam->group_id);

        return $this->withViewerData(Exam::query()->whereKey($exam->id), $studentId)->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $attributes  title, max_score, mode, and exam_date (offline) or opens_at, closes_at, duration_minutes, instructions (online)
     * @param  list<UploadedFile>  $uploads  the exam paper (online exams)
     */
    public function create(Group $group, User $author, array $attributes, array $uploads = []): Exam
    {
        $this->attachments->assertCapacity(0, count($uploads));
        $written = $this->attachments->write($uploads, $this->directory($group->id));
        try {
            $exam = DB::transaction(function () use ($group, $author, $attributes, $written): Exam {
                $exam = new Exam($this->normalized($attributes));
                $exam->group_id = $group->id;
                $exam->created_by = $author->id;
                $exam->save();
                $this->attachments->attach($written, ['exam_id' => $exam->id], $author->id);

                return $exam;
            });
        } catch (Throwable $exception) {
            $this->attachments->discard($written);

            throw $exception;
        }
        if ($exam->isOnline()) {
            $this->notifier->examScheduled($exam);
        }

        return $this->show($exam, null);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Exam $exam, array $attributes): Exam
    {
        DB::transaction(function () use ($exam, $attributes): void {
            $locked = Exam::query()->lockForUpdate()->findOrFail($exam->id);
            if (array_key_exists('max_score', $attributes)) {
                $highest = $locked->isOnline() ? $locked->attempts()->max('score') : $locked->marks()->max('score');
                if ($highest !== null && (float) $attributes['max_score'] < (float) $highest) {
                    throw new ConflictException('The maximum score cannot drop below a mark already recorded.', 'max_score_below_marks', ['exam_id' => $locked->id]);
                }
                if ($locked->isOnline() && $locked->questions()->exists()) {
                    // With questions, the maximum is the sum of their points.
                    unset($attributes['max_score']);
                }
            }
            $opensChanges = array_key_exists('opens_at', $attributes) && ! CarbonImmutable::parse((string) $attributes['opens_at'])->equalTo($locked->opens_at);
            $durationChanges = array_key_exists('duration_minutes', $attributes) && (int) $attributes['duration_minutes'] !== $locked->duration_minutes;
            if ($locked->isOnline() && ($opensChanges || $durationChanges) && $locked->attempts()->exists()) {
                throw new ConflictException('The start and duration cannot change once a student started the exam.', 'exam_has_attempts', ['exam_id' => $locked->id]);
            }
            $locked->fill($this->normalized($attributes + ['mode' => $locked->mode->value]));
            if ($locked->isOnline() && $locked->closes_at <= $locked->opens_at) {
                throw new ConflictException('The exam must close after it opens.', 'exam_window_invalid', ['exam_id' => $locked->id]);
            }
            $locked->save();
        });

        return $this->show($exam, null);
    }

    public function delete(Exam $exam): void
    {
        $paths = DB::transaction(function () use ($exam): array {
            $locked = Exam::query()->lockForUpdate()->findOrFail($exam->id);
            if ($locked->marks()->exists() || $locked->attempts()->exists()) {
                throw new ResourceInUseException(['exam_id' => $locked->id], 'An exam with marks or attempts cannot be deleted.');
            }
            $paths = $this->attachments->detach($locked->attachments()->get());
            ExamQuestion::query()->where('exam_id', $locked->id)->delete();
            $locked->delete();

            return $paths;
        });
        $this->attachments->removeFiles($paths);
    }

    /**
     * @param  list<UploadedFile>  $uploads
     */
    public function addAttachments(Exam $exam, User $uploader, array $uploads): Exam
    {
        $written = $this->attachments->write($uploads, $this->directory($exam->group_id));
        try {
            DB::transaction(function () use ($exam, $uploader, $written): void {
                $locked = Exam::query()->lockForUpdate()->findOrFail($exam->id);
                $this->attachments->assertCapacity($locked->attachments()->count(), count($written));
                $this->attachments->attach($written, ['exam_id' => $locked->id], $uploader->id);
            });
        } catch (Throwable $exception) {
            $this->attachments->discard($written);

            throw $exception;
        }

        return $this->show($exam, null);
    }

    /**
     * The exam paper can change until the first student starts the exam.
     */
    public function removeAttachment(Attachment $attachment): void
    {
        $paths = DB::transaction(function () use ($attachment): array {
            $exam = Exam::query()->lockForUpdate()->findOrFail($attachment->exam_id);
            if ($exam->attempts()->exists()) {
                throw new ConflictException('The exam paper cannot change once a student started the exam.', 'exam_has_attempts', ['exam_id' => $exam->id]);
            }

            return $this->attachments->detach(collect([$attachment]));
        });
        $this->attachments->removeFiles($paths);
    }

    /**
     * Every student and their mark. A student sees only their own line, and their mark only once published.
     *
     * @return list<RosterEntry>
     */
    public function marks(Exam $exam, ?int $studentId): array
    {
        $hidden = $studentId !== null && ! $exam->resultsPublished();

        return $this->roster->build($exam->group, $hidden ? collect() : $exam->marks()->get(), $studentId);
    }

    /**
     * Record marks of an offline exam for students who have none yet. Re-sending a recorded mark is accepted and may
     * update its note; a different mark is refused with correction_required.
     *
     * @param  list<array{student_id: int, score?: string|int|float|null, is_absent?: bool, note?: string|null}>  $entries
     * @return list<int> the students who received a new mark
     */
    public function recordMarks(Exam $exam, array $entries): array
    {
        if ($exam->isOnline()) {
            throw new ConflictException('An online exam is graded from its attempts.', 'exam_is_online', ['exam_id' => $exam->id]);
        }
        $marked = DB::transaction(function () use ($exam, $entries): array {
            $locked = Exam::query()->with('group')->lockForUpdate()->findOrFail($exam->id);
            $enrolled = $locked->group->activeEnrollments()->pluck('student_id')->map(static fn ($id): int => (int) $id)->all();
            $existing = $locked->marks()->get()->keyBy('student_id');
            $marked = [];

            foreach ($entries as $entry) {
                $studentId = (int) $entry['student_id'];
                $context = ['exam_id' => $locked->id, 'student_id' => $studentId];
                $absent = (bool) ($entry['is_absent'] ?? false);
                $score = $absent ? null : $this->normalize($entry['score'] ?? null);
                $this->assertWithinMaximum($locked, $score);
                $mark = $existing->get($studentId);

                if ($mark !== null) {
                    if ($mark->score !== $score || $mark->is_absent !== $absent) {
                        throw new CorrectionRequiredException($context);
                    }
                    if (array_key_exists('note', $entry)) {
                        $mark->note = $entry['note'];
                        $mark->save();
                    }

                    continue;
                }
                if (! in_array($studentId, $enrolled, true)) {
                    throw new StudentNotEnrolledException($context);
                }
                ExamMark::query()->create([
                    'exam_id' => $locked->id,
                    'student_id' => $studentId,
                    'score' => $score,
                    'is_absent' => $absent,
                    'note' => $entry['note'] ?? null,
                ]);
                $marked[] = $studentId;
            }

            return $marked;
        });
        if ($exam->resultsPublished()) {
            $this->notifier->examGraded($exam, $marked, 'late:'.CarbonImmutable::now()->getTimestamp());
        }

        return $marked;
    }

    public function correct(ExamMark $mark, User $corrector, string|int|float|null $score, bool $absent, string $reason): ExamMark
    {
        return DB::transaction(function () use ($mark, $corrector, $score, $absent, $reason): ExamMark {
            $locked = ExamMark::query()->with('exam')->lockForUpdate()->findOrFail($mark->id);
            $newScore = $absent ? null : $this->normalize($score);
            $this->assertWithinMaximum($locked->exam, $newScore);
            if ($locked->score === $newScore && $locked->is_absent === $absent) {
                throw new ConflictException('The new mark is the same as the recorded one.', 'correction_unchanged', ['exam_mark_id' => $locked->id]);
            }
            ExamMarkCorrection::query()->create([
                'exam_mark_id' => $locked->id,
                'old_score' => $locked->score,
                'new_score' => $newScore,
                'reason' => $reason,
                'corrected_by' => $corrector->id,
            ]);
            $locked->score = $newScore;
            $locked->is_absent = $absent;
            $locked->save();

            return $locked;
        });
    }

    /**
     * @return Collection<int, ExamMarkCorrection>
     */
    public function corrections(ExamMark $mark): Collection
    {
        return $mark->corrections()->with('corrector:id,name')->orderByDesc('id')->get();
    }

    /**
     * Make the results visible to the students and tell everyone who has one: a mark (offline) or a graded attempt
     * (online). Publishing again is harmless; results recorded afterwards are visible and notified at once.
     */
    public function publish(Exam $exam): Exam
    {
        if ($exam->isOnline() && ! $exam->resultsPublished() && $exam->closes_at !== null && $exam->closes_at->isFuture()) {
            throw new ConflictException('The exam is still open; publish its results once it closes.', 'exam_still_open', ['exam_id' => $exam->id]);
        }
        $this->finalizer->finalizeExpired($exam->group_id);
        [$published, $first] = DB::transaction(function () use ($exam): array {
            $locked = Exam::query()->lockForUpdate()->findOrFail($exam->id);
            $first = ! $locked->resultsPublished();
            if ($first) {
                $locked->results_published_at = CarbonImmutable::now();
                $locked->save();
            }

            return [$locked, $first];
        });
        if ($first) {
            $students = $published->isOnline()
                ? $published->attempts()->whereNotNull('graded_at')->pluck('student_id')
                : $published->marks()->pluck('student_id');
            $this->notifier->examGraded($published, $students->map(static fn ($id): int => (int) $id)->values()->all());
        }

        return $this->show($published, null);
    }

    /**
     * Counts for whoever runs the group, and the student's own mark and attempt for a student.
     *
     * @param  Builder<Exam>  $query
     * @return Builder<Exam>
     */
    private function withViewerData(Builder $query, ?int $studentId): Builder
    {
        $query->with('attachments')->withCount(['questions', 'marks', 'attempts', 'attempts as graded_attempts_count' => fn (Builder $q) => $q->whereNotNull('graded_at')]);
        if ($studentId !== null) {
            $query->with([
                'marks' => fn ($own) => $own->where('student_id', $studentId),
                'attempts' => fn ($own) => $own->where('student_id', $studentId),
            ]);
        }

        return $query;
    }

    /**
     * An online exam is dated by the day it opens (in UTC, like every other timestamp).
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function normalized(array $attributes): array
    {
        $mode = ExamMode::from((string) ($attributes['mode'] ?? ExamMode::Offline->value));
        if ($mode === ExamMode::Online && isset($attributes['opens_at'])) {
            $attributes['exam_date'] = CarbonImmutable::parse((string) $attributes['opens_at'])->setTimezone(InstituteClock::timezone())->toDateString();
        }

        return $attributes;
    }

    /**
     * Scores are compared and stored as two-decimal strings, the way the decimal cast reads them back.
     */
    private function normalize(string|int|float|null $score): ?string
    {
        return $score === null ? null : number_format((float) $score, 2, '.', '');
    }

    private function assertWithinMaximum(Exam $exam, ?string $score): void
    {
        if ($score !== null && (float) $score > (float) $exam->max_score) {
            throw new ConflictException("A mark cannot exceed the exam maximum of {$exam->max_score}.", 'mark_exceeds_maximum', ['exam_id' => $exam->id]);
        }
    }

    private function directory(int $groupId): string
    {
        return config('institute.uploads.exams.directory').'/'.$groupId;
    }
}
