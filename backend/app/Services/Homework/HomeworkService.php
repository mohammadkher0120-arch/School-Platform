<?php

declare(strict_types=1);

namespace App\Services\Homework;

use App\Exceptions\ConflictException;
use App\Exceptions\ResourceInUseException;
use App\Exceptions\SubmissionClosedException;
use App\Exceptions\SubmissionGradedException;
use App\Models\Attachment;
use App\Models\Group;
use App\Models\HomeworkAssignment;
use App\Models\HomeworkSubmission;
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
 * Homework of a group, the one submission each student hands in, grading, and publishing the results: a grade stays
 * hidden from the student until the teacher publishes the results of that homework.
 */
final class HomeworkService
{
    public function __construct(
        private readonly AttachmentStore $attachments,
        private readonly GroupRoster $roster,
        private readonly AccessScope $scope,
        private readonly Notifier $notifier,
    ) {}

    /**
     * The group's homework, latest due first. A student viewer also gets their own submission on each item; whoever
     * runs the group gets the counts of submissions and of graded ones.
     *
     * @return Collection<int, HomeworkAssignment>
     */
    public function list(Group $group, ?int $studentId): Collection
    {
        return $group->homework()
            ->with('attachments')
            ->withCount(['submissions', 'submissions as graded_count' => fn (Builder $query) => $query->whereNotNull('graded_at')])
            ->when($studentId !== null, fn ($query) => $query->with(['submissions' => fn ($own) => $own->where('student_id', $studentId)->with('attachments')]))
            ->orderByDesc('due_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @param  array{title: string, description: string, due_at: string, max_score?: string|float|int|null, allow_late?: bool}  $attributes
     * @param  list<UploadedFile>  $uploads
     */
    public function create(Group $group, User $author, array $attributes, array $uploads): HomeworkAssignment
    {
        $this->attachments->assertCapacity(0, count($uploads));
        $written = $this->attachments->write($uploads, $this->directory($group->id));

        try {
            $assignment = DB::transaction(function () use ($group, $author, $attributes, $written): HomeworkAssignment {
                $assignment = new HomeworkAssignment($attributes);
                $assignment->group_id = $group->id;
                $assignment->created_by = $author->id;
                $assignment->save();
                $this->attachments->attach($written, ['assignment_id' => $assignment->id], $author->id);

                return $assignment;
            });
        } catch (Throwable $exception) {
            $this->attachments->discard($written);

            throw $exception;
        }
        $this->notifier->homeworkAssigned($assignment);

        return $assignment->load('attachments')->loadCount(['submissions', 'submissions as graded_count' => fn (Builder $query) => $query->whereNotNull('graded_at')]);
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

            return $locked->load('attachments')->loadCount(['submissions', 'submissions as graded_count' => fn (Builder $query) => $query->whereNotNull('graded_at')]);
        });
    }

    /**
     * More files on the homework itself (the teacher's material for it).
     *
     * @param  list<UploadedFile>  $uploads
     */
    public function addAttachments(HomeworkAssignment $assignment, User $uploader, array $uploads): HomeworkAssignment
    {
        $written = $this->attachments->write($uploads, $this->directory($assignment->group_id));
        try {
            DB::transaction(function () use ($assignment, $uploader, $written): void {
                $locked = HomeworkAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
                $this->attachments->assertCapacity($locked->attachments()->count(), count($written));
                $this->attachments->attach($written, ['assignment_id' => $locked->id], $uploader->id);
            });
        } catch (Throwable $exception) {
            $this->attachments->discard($written);

            throw $exception;
        }

        return $assignment->refresh()->load('attachments')->loadCount(['submissions', 'submissions as graded_count' => fn (Builder $query) => $query->whereNotNull('graded_at')]);
    }

    /**
     * Homework can only be deleted before anyone handed something in.
     */
    public function delete(HomeworkAssignment $assignment): void
    {
        $paths = DB::transaction(function () use ($assignment): array {
            $locked = HomeworkAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            if ($locked->submissions()->exists()) {
                throw new ResourceInUseException(['assignment_id' => $locked->id], 'Homework with submissions cannot be deleted.');
            }
            $paths = $this->attachments->detach($locked->attachments()->get());
            $locked->delete();

            return $paths;
        });
        $this->attachments->removeFiles($paths);
    }

    /**
     * @return list<RosterEntry>
     */
    public function submissions(HomeworkAssignment $assignment): array
    {
        return $this->roster->build($assignment->group, $assignment->submissions()->with(['grader:id,name', 'attachments'])->get());
    }

    public function submissionOf(HomeworkAssignment $assignment, int $studentId): ?HomeworkSubmission
    {
        return $assignment->submissions()->with('attachments')->where('student_id', $studentId)->first();
    }

    /**
     * Hand in or revise the student's work: the text is replaced, the listed files are removed and the new ones added.
     * The result must keep some text or at least one file. The first hand-in notifies the group's teacher.
     *
     * @param  list<UploadedFile>  $uploads
     * @param  list<int>  $removeIds
     */
    public function submit(HomeworkAssignment $assignment, Student $student, ?string $body, array $uploads, array $removeIds): HomeworkSubmission
    {
        $now = CarbonImmutable::now();
        $context = ['assignment_id' => $assignment->id, 'student_id' => $student->id];
        if (! $assignment->acceptsSubmissionsAt($now)) {
            throw new SubmissionClosedException($context);
        }
        $written = $this->attachments->write($uploads, $this->directory($assignment->group_id).'/submissions');

        try {
            [$submission, $removed, $created] = DB::transaction(function () use ($assignment, $student, $body, $written, $removeIds, $now, $context): array {
                $submission = HomeworkSubmission::query()
                    ->where('assignment_id', $assignment->id)
                    ->where('student_id', $student->id)
                    ->lockForUpdate()
                    ->first() ?? new HomeworkSubmission;
                if ($submission->exists && $submission->isGraded()) {
                    throw new SubmissionGradedException($context);
                }
                $created = ! $submission->exists;
                $current = $created ? collect() : $submission->attachments()->get();
                $removing = $current->whereIn('id', $removeIds);
                $remaining = $current->count() - $removing->count();
                $this->attachments->assertCapacity($remaining, count($written));
                $text = $body === null || trim($body) === '' ? null : $body;
                if ($text === null && $remaining + count($written) === 0) {
                    throw ValidationException::withMessages(['body' => 'Write an answer or attach at least one file.']);
                }

                $submission->assignment_id = $assignment->id;
                $submission->student_id = $student->id;
                $submission->body = $text;
                $submission->submitted_at = $now;
                $submission->is_late = $now->greaterThan($assignment->due_at);
                $submission->save();
                $removed = $this->attachments->detach($removing);
                $this->attachments->attach($written, ['submission_id' => $submission->id], $student->user_id);

                return [$submission, $removed, $created];
            });
        } catch (Throwable $exception) {
            $this->attachments->discard($written);

            throw $exception;
        }
        $this->attachments->removeFiles($removed);
        if ($created) {
            $this->notifier->homeworkSubmitted($submission, $assignment, $student->full_name);
        }

        return $submission->load('attachments');
    }

    /**
     * Remove one file of the student's submission while it can still change.
     */
    public function removeSubmissionFile(Attachment $attachment): void
    {
        $paths = DB::transaction(function () use ($attachment): array {
            $submission = HomeworkSubmission::query()->with('assignment')->lockForUpdate()->findOrFail($attachment->submission_id);
            $context = ['assignment_id' => $submission->assignment_id, 'student_id' => $submission->student_id];
            if ($submission->isGraded()) {
                throw new SubmissionGradedException($context);
            }
            if (! $submission->assignment->acceptsSubmissionsAt(CarbonImmutable::now())) {
                throw new SubmissionClosedException($context);
            }
            if ($submission->body === null && $submission->attachments()->count() <= 1) {
                throw ValidationException::withMessages(['attachments' => 'A submission keeps some text or at least one file.']);
            }

            return $this->attachments->detach(collect([$attachment]));
        });
        $this->attachments->removeFiles($paths);
    }

    /**
     * Remove one file of the homework itself.
     */
    public function removeAssignmentFile(Attachment $attachment): void
    {
        $paths = DB::transaction(fn (): array => $this->attachments->detach(collect([$attachment])));
        $this->attachments->removeFiles($paths);
    }

    /**
     * Grade (or re-grade) a submission. The student is told only once the results are published.
     */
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
        if ($graded->assignment->resultsPublished()) {
            $this->notifier->homeworkGraded($graded);
        }

        return $graded;
    }

    /**
     * Make the grades of this homework visible to its students and tell each graded student. Publishing again is
     * harmless; grades given afterwards are visible (and notified) at once.
     */
    public function publish(HomeworkAssignment $assignment): HomeworkAssignment
    {
        [$published, $first] = DB::transaction(function () use ($assignment): array {
            $locked = HomeworkAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            $first = ! $locked->resultsPublished();
            if ($first) {
                $locked->results_published_at = CarbonImmutable::now();
                $locked->save();
            }

            return [$locked, $first];
        });
        if ($first) {
            foreach ($published->submissions()->whereNotNull('graded_at')->get() as $submission) {
                $this->notifier->homeworkGraded($submission);
            }
        }

        return $published->load('attachments')->loadCount(['submissions', 'submissions as graded_count' => fn (Builder $query) => $query->whereNotNull('graded_at')]);
    }

    /**
     * One keyset page of the homework of every group the student attends, soonest due first. A grade counts as
     * graded for the student only once the results are published.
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
            ->with(['group:id,name', 'attachments', 'submissions' => fn ($q) => $own($q)->with('attachments')]);

        match ($filters['state']) {
            'graded' => $query->whereNotNull('results_published_at')
                ->whereHas('submissions', fn (Builder $q) => $own($q)->whereNotNull('graded_at')),
            'submitted' => $query->whereHas('submissions', fn (Builder $q) => $own($q))
                ->where(fn (Builder $q) => $q->whereNull('results_published_at')
                    ->orWhereHas('submissions', fn (Builder $mine) => $own($mine)->whereNull('graded_at'))),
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
            ->with(['assignment:id,group_id,title,due_at,max_score,results_published_at', 'assignment.group:id,name', 'student', 'attachments']);
        Keyset::apply($query, $filters['after_id'], 'homework_submissions', ['submitted_at' => 'asc']);

        return $query->get();
    }

    private function directory(int $groupId): string
    {
        return config('institute.uploads.homework.directory').'/'.$groupId;
    }
}
