<?php

declare(strict_types=1);

namespace App\Services\Homework;

use App\Exceptions\ConflictException;
use App\Exceptions\ResourceInUseException;
use App\Exceptions\SubmissionClosedException;
use App\Exceptions\SubmissionGradedException;
use App\Models\Group;
use App\Models\HomeworkAssignment;
use App\Models\HomeworkSubmission;
use App\Models\Student;
use App\Models\User;
use App\Services\Access\AccessScope;
use App\Services\Files\PrivateFileStore;
use App\Services\Groups\GroupRoster;
use App\Services\Groups\RosterEntry;
use App\Services\Notifications\Notifier;
use App\Support\Keyset;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class HomeworkService
{
    public function __construct(
        private readonly PrivateFileStore $files,
        private readonly GroupRoster $roster,
        private readonly AccessScope $scope,
        private readonly Notifier $notifier,
    ) {}

    /**
     * The group's homework, latest due first. A student viewer also gets their own submission on each item.
     *
     * @return Collection<int, HomeworkAssignment>
     */
    public function list(Group $group, ?int $studentId): Collection
    {
        return $group->homework()
            ->withCount('submissions')
            ->when($studentId !== null, fn ($query) => $query->with(['submissions' => fn ($own) => $own->where('student_id', $studentId)]))
            ->orderByDesc('due_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @param  array{title: string, description: string, due_at: string, max_score?: string|float|int|null, allow_late?: bool}  $attributes
     */
    public function create(Group $group, User $author, array $attributes, ?UploadedFile $attachment): HomeworkAssignment
    {
        $stored = $attachment === null ? null : $this->files->store($attachment, $this->directory($group->id));

        try {
            $assignment = DB::transaction(function () use ($group, $author, $attributes, $stored): HomeworkAssignment {
                $assignment = new HomeworkAssignment($attributes);
                $assignment->group_id = $group->id;
                $assignment->created_by = $author->id;
                $assignment->attachment_path = $stored?->path;
                $assignment->save();

                return $assignment;
            });
        } catch (Throwable $exception) {
            $this->files->delete($stored?->path);

            throw $exception;
        }
        $this->notifier->homeworkAssigned($assignment);

        return $assignment;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(HomeworkAssignment $assignment, array $attributes): HomeworkAssignment
    {
        return DB::transaction(function () use ($assignment, $attributes): HomeworkAssignment {
            $locked = HomeworkAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            if (array_key_exists('max_score', $attributes)) {
                $highest = $locked->submissions()->max('score');
                if ($highest !== null && ($attributes['max_score'] === null || (float) $attributes['max_score'] < (float) $highest)) {
                    throw new ConflictException('The maximum score cannot drop below a score already given.', 'max_score_below_grades', ['assignment_id' => $locked->id]);
                }
            }
            $locked->fill($attributes)->save();

            return $locked;
        });
    }

    /**
     * Homework can only be deleted before anyone handed something in.
     */
    public function delete(HomeworkAssignment $assignment): void
    {
        $path = DB::transaction(function () use ($assignment): ?string {
            $locked = HomeworkAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            if ($locked->submissions()->exists()) {
                throw new ResourceInUseException(['assignment_id' => $locked->id], 'Homework with submissions cannot be deleted.');
            }
            $locked->delete();

            return $locked->attachment_path;
        });
        $this->files->delete($path);
    }

    /**
     * @return list<RosterEntry>
     */
    public function submissions(HomeworkAssignment $assignment): array
    {
        return $this->roster->build($assignment->group, $assignment->submissions()->with('grader:id,name')->get());
    }

    public function submissionOf(HomeworkAssignment $assignment, int $studentId): ?HomeworkSubmission
    {
        return $assignment->submissions()->where('student_id', $studentId)->first();
    }

    /**
     * Hand in or replace the student's work. The text is replaced; a new file replaces the old one, and without a new
     * file the previous one is kept.
     */
    public function submit(HomeworkAssignment $assignment, Student $student, ?string $body, ?UploadedFile $attachment): HomeworkSubmission
    {
        $now = CarbonImmutable::now();
        $context = ['assignment_id' => $assignment->id, 'student_id' => $student->id];
        if (! $assignment->acceptsSubmissionsAt($now)) {
            throw new SubmissionClosedException($context);
        }
        $stored = $attachment === null ? null : $this->files->store($attachment, $this->directory($assignment->group_id).'/submissions');

        try {
            [$submission, $replaced] = DB::transaction(function () use ($assignment, $student, $body, $stored, $now, $context): array {
                $submission = HomeworkSubmission::query()
                    ->where('assignment_id', $assignment->id)
                    ->where('student_id', $student->id)
                    ->lockForUpdate()
                    ->first() ?? new HomeworkSubmission;
                if ($submission->exists && $submission->isGraded()) {
                    throw new SubmissionGradedException($context);
                }
                $replaced = null;
                $submission->assignment_id = $assignment->id;
                $submission->student_id = $student->id;
                $submission->body = $body;
                if ($stored !== null) {
                    $replaced = $submission->attachment_path;
                    $submission->attachment_path = $stored->path;
                }
                $submission->submitted_at = $now;
                $submission->is_late = $now->greaterThan($assignment->due_at);
                $submission->save();

                return [$submission, $replaced];
            });
        } catch (Throwable $exception) {
            $this->files->delete($stored?->path);

            throw $exception;
        }
        $this->files->delete($replaced);

        return $submission;
    }

    public function grade(HomeworkSubmission $submission, User $grader, string|int|float|null $score, ?string $feedback): HomeworkSubmission
    {
        $graded = DB::transaction(function () use ($submission, $grader, $score, $feedback): HomeworkSubmission {
            $locked = HomeworkSubmission::query()->lockForUpdate()->findOrFail($submission->id);
            $locked->score = $score === null ? null : (string) $score;
            $locked->feedback = $feedback;
            $locked->graded_by = $grader->id;
            $locked->graded_at = CarbonImmutable::now();
            $locked->save();

            return $locked;
        });
        $this->notifier->homeworkGraded($graded);

        return $graded;
    }

    /**
     * One keyset page of the homework of every group the student attends, soonest due first.
     *
     * @param  array{after_id: int|null, state: string|null}  $filters
     * @return Collection<int, HomeworkAssignment>
     */
    public function forStudent(int $studentId, array $filters): Collection
    {
        $now = CarbonImmutable::now();
        // Used both inside whereHas (a Builder) and as an eager-load constraint (a relation).
        $own = fn ($query) => $query->where('student_id', $studentId);
        $query = HomeworkAssignment::query()
            ->whereHas('group.enrollments', fn (Builder $enrollments) => $enrollments
                ->where('student_id', $studentId)
                ->whereIn('status', AccessScope::accessStatuses()))
            ->with(['group:id,name', 'submissions' => $own]);

        match ($filters['state']) {
            'graded' => $query->whereHas('submissions', fn (Builder $q) => $own($q)->whereNotNull('graded_at')),
            'submitted' => $query->whereHas('submissions', fn (Builder $q) => $own($q)->whereNull('graded_at')),
            'pending' => $query->whereDoesntHave('submissions', $own)
                ->where(fn (Builder $q) => $q->where('due_at', '>=', $now)->orWhere('allow_late', true)),
            'missed' => $query->whereDoesntHave('submissions', $own)->where('due_at', '<', $now)->where('allow_late', false),
            default => null,
        };
        Keyset::apply($query, $filters['after_id'], 'homework_assignments', ['due_at' => 'asc']);

        return $query->get();
    }

    /**
     * One keyset page of the ungraded submissions in the groups the account runs, oldest first.
     *
     * @param  array{after_id: int|null, group_id: string|null}  $filters
     * @return Collection<int, HomeworkSubmission>
     */
    public function pendingFor(User $user, array $filters): Collection
    {
        $groups = $this->scope->managesAllGroups($user)
            ? Group::query()->select('id')
            : Group::query()->select('id')->where('teacher_id', $this->scope->teacherId($user) ?? 0);
        $query = HomeworkSubmission::query()
            ->whereNull('graded_at')
            ->whereHas('assignment', fn (Builder $assignments) => $assignments
                ->whereIn('group_id', $groups)
                ->when($filters['group_id'] !== null, fn (Builder $q) => $q->where('group_id', (int) $filters['group_id'])))
            ->with(['assignment:id,group_id,title,due_at,max_score', 'assignment.group:id,name', 'student']);
        Keyset::apply($query, $filters['after_id'], 'homework_submissions', ['submitted_at' => 'asc']);

        return $query->get();
    }

    public function downloadAttachment(HomeworkAssignment $assignment): StreamedResponse
    {
        if ($assignment->attachment_path === null) {
            throw new ConflictException('This homework has no attachment.', 'attachment_missing', ['assignment_id' => $assignment->id]);
        }

        return $this->files->download($assignment->attachment_path, $assignment->title);
    }

    public function downloadSubmission(HomeworkSubmission $submission): StreamedResponse
    {
        if ($submission->attachment_path === null) {
            throw new ConflictException('This submission has no attachment.', 'attachment_missing', ['submission_id' => $submission->id]);
        }

        return $this->files->download($submission->attachment_path, $submission->assignment->title.' - '.$submission->student->full_name);
    }

    private function directory(int $groupId): string
    {
        return config('institute.uploads.homework.directory').'/'.$groupId;
    }
}
