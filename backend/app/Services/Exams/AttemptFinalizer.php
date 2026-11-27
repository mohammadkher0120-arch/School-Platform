<?php

declare(strict_types=1);

namespace App\Services\Exams;

use App\Models\Exam;
use App\Models\ExamAnswer;
use App\Models\ExamAttempt;
use App\Models\ExamQuestion;
use App\Services\Notifications\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Closes an attempt: when the student hands it in, or at its deadline when they did not. Choice questions are scored
 * at once; an attempt with nothing left for a person to read (no written answer, no uploaded sheet, and questions to
 * score) is graded on the spot. Closing notifies the group's teacher.
 */
final class AttemptFinalizer
{
    public function __construct(private readonly Notifier $notifier) {}

    /**
     * Close every attempt whose time ran out, optionally only in one group or for one student. Called before attempts
     * are read and by the exams:finalize-expired command.
     */
    public function finalizeExpired(?int $groupId = null, ?int $studentId = null): int
    {
        $expired = ExamAttempt::query()
            ->whereNull('submitted_at')
            ->where('deadline_at', '<=', CarbonImmutable::now())
            ->when($groupId !== null, fn (Builder $query) => $query->whereHas('exam', fn (Builder $exams) => $exams->where('group_id', $groupId)))
            ->when($studentId !== null, fn (Builder $query) => $query->where('student_id', $studentId))
            ->pluck('id');
        foreach ($expired as $id) {
            $this->finish((int) $id, null);
        }

        return $expired->count();
    }

    /**
     * Close the attempt at the given moment (null: its deadline). Returns false when it was already closed.
     */
    public function finish(int $attemptId, ?CarbonImmutable $at): bool
    {
        $result = DB::transaction(function () use ($attemptId, $at): ?ExamAttempt {
            $attempt = ExamAttempt::query()->lockForUpdate()->findOrFail($attemptId);
            if ($attempt->isSubmitted()) {
                return null;
            }
            $exam = Exam::query()->with('questions.options')->findOrFail($attempt->exam_id);
            $answers = $attempt->answers()->get()->keyBy('question_id');
            $auto = 0.0;
            $total = 0.0;
            $needsTeacher = $exam->questions->isEmpty() || $attempt->attachments()->exists();

            foreach ($exam->questions as $question) {
                $answer = $answers->get($question->id) ?? new ExamAnswer(['attempt_id' => $attempt->id, 'question_id' => $question->id]);
                if ($question->kind->isAutomatic()) {
                    $answer->points = $this->isCorrect($question, $answer) ? $question->points : '0.00';
                    $auto += (float) $answer->points;
                } elseif (trim((string) $answer->text_answer) === '') {
                    $answer->points = '0.00';
                } else {
                    $answer->points = null;
                    $needsTeacher = true;
                }
                $answer->save();
                $total += (float) ($answer->points ?? 0);
            }

            $attempt->submitted_at = $at === null || $at->greaterThan($attempt->deadline_at) ? $attempt->deadline_at : $at;
            $attempt->auto_score = number_format($auto, 2, '.', '');
            if (! $needsTeacher) {
                $attempt->score = number_format($total, 2, '.', '');
                $attempt->graded_at = CarbonImmutable::now();
            }
            $attempt->save();

            return $attempt;
        });
        if ($result === null) {
            return false;
        }
        $exam = $result->exam()->with('group')->firstOrFail();
        $this->notifier->examSubmitted($result, $exam, (string) $result->student()->value('full_name'));
        if ($result->isGraded() && $exam->resultsPublished()) {
            $this->notifier->examGraded($exam, [$result->student_id], 'attempt:'.$result->id);
        }

        return true;
    }

    /**
     * A choice question is right when exactly the correct options were chosen.
     */
    private function isCorrect(ExamQuestion $question, ExamAnswer $answer): bool
    {
        $chosen = array_values(array_unique(array_map('intval', $answer->selected_option_ids ?? [])));
        sort($chosen);
        $correct = $question->correctOptionIds();

        return $chosen !== [] && $chosen === $correct;
    }
}
