<?php

declare(strict_types=1);

namespace App\Services\Exams;

use App\Exceptions\ConflictException;
use App\Exceptions\CorrectionRequiredException;
use App\Exceptions\ResourceInUseException;
use App\Exceptions\StudentNotEnrolledException;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamMarkCorrection;
use App\Models\Group;
use App\Models\User;
use App\Services\Groups\GroupRoster;
use App\Services\Groups\RosterEntry;
use App\Services\Notifications\Notifier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Exams and marks. Like attendance, a recorded mark only changes through a correction with a reason.
 */
final class ExamService
{
    public function __construct(
        private readonly GroupRoster $roster,
        private readonly Notifier $notifier,
    ) {}

    /**
     * @return Collection<int, Exam>
     */
    public function list(Group $group, ?int $studentId): Collection
    {
        return $group->exams()
            ->withCount('marks')
            ->when($studentId !== null, fn ($query) => $query->with(['marks' => fn ($own) => $own->where('student_id', $studentId)]))
            ->orderByDesc('exam_date')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @param  array{title: string, exam_date: string, max_score: string|int|float}  $attributes
     */
    public function create(Group $group, User $author, array $attributes): Exam
    {
        $exam = new Exam($attributes);
        $exam->group_id = $group->id;
        $exam->created_by = $author->id;
        $exam->save();

        return $exam;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Exam $exam, array $attributes): Exam
    {
        return DB::transaction(function () use ($exam, $attributes): Exam {
            $locked = Exam::query()->lockForUpdate()->findOrFail($exam->id);
            if (array_key_exists('max_score', $attributes)) {
                $highest = $locked->marks()->max('score');
                if ($highest !== null && (float) $attributes['max_score'] < (float) $highest) {
                    throw new ConflictException('The maximum score cannot drop below a mark already recorded.', 'max_score_below_marks', ['exam_id' => $locked->id]);
                }
            }
            $locked->fill($attributes)->save();

            return $locked;
        });
    }

    public function delete(Exam $exam): void
    {
        DB::transaction(function () use ($exam): void {
            $locked = Exam::query()->lockForUpdate()->findOrFail($exam->id);
            if ($locked->marks()->exists()) {
                throw new ResourceInUseException(['exam_id' => $locked->id], 'An exam with marks cannot be deleted.');
            }
            $locked->delete();
        });
    }

    /**
     * @return list<RosterEntry>
     */
    public function marks(Exam $exam, ?int $studentId): array
    {
        return $this->roster->build($exam->group, $exam->marks()->get(), $studentId);
    }

    /**
     * Record marks for students who have none yet. Re-sending a recorded mark is accepted and may update its note;
     * a different mark is refused with correction_required.
     *
     * @param  list<array{student_id: int, score?: string|int|float|null, is_absent?: bool, note?: string|null}>  $entries
     * @return list<int> the students who received a new mark
     */
    public function recordMarks(Exam $exam, array $entries): array
    {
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
        $this->notifier->examGraded($exam, $marked);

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
}
