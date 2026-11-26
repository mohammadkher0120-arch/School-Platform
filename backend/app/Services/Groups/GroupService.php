<?php

declare(strict_types=1);

namespace App\Services\Groups;

use App\Exceptions\ConflictException;
use App\Exceptions\ResourceInUseException;
use App\Models\Course;
use App\Models\Group;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Access\AccessScope;
use App\Services\Chat\ChatService;
use App\Support\Keyset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class GroupService
{
    /** The relations every group response includes. */
    public const RELATIONS = ['course', 'teacher'];

    public function __construct(
        private readonly AccessScope $scope,
        private readonly ChatService $chat,
    ) {}

    /**
     * One keyset page of the groups the account may open, newest start date first.
     *
     * @param  array{after_id: int|null, course_id: string|null, teacher_id: string|null, status: string|null, search: string|null}  $filters
     * @return Collection<int, Group>
     */
    public function list(User $user, array $filters): Collection
    {
        $query = $this->scope->visibleGroups($user)->with(self::RELATIONS)->withCount('activeEnrollments')
            ->when($filters['course_id'] !== null, fn (Builder $q) => $q->where('course_id', (int) $filters['course_id']))
            ->when($filters['teacher_id'] !== null, fn (Builder $q) => $q->where('teacher_id', (int) $filters['teacher_id']))
            ->when($filters['status'] !== null, fn (Builder $q) => $q->where('status', $filters['status']))
            ->when($filters['search'] !== null, fn (Builder $q) => $q->whereRaw('lower(name) like ?', [Keyset::contains((string) $filters['search'])]));
        Keyset::apply($query, $filters['after_id'], 'groups', ['start_date' => 'desc']);

        return $query->get();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Group
    {
        return DB::transaction(function () use ($attributes): Group {
            $this->assertCourseOpen((int) $attributes['course_id']);
            $this->assertTeacherActive((int) $attributes['teacher_id']);

            $group = Group::query()->create($attributes);
            // Every group has its chat room from the start, with its teacher in it.
            $this->chat->openGroupConversation($group);

            return $group;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Group $group, array $attributes): Group
    {
        return DB::transaction(function () use ($group, $attributes): Group {
            $locked = Group::query()->lockForUpdate()->findOrFail($group->id);

            if (array_key_exists('course_id', $attributes) && (int) $attributes['course_id'] !== $locked->course_id) {
                $this->assertCourseOpen((int) $attributes['course_id']);
            }
            if (array_key_exists('teacher_id', $attributes) && (int) $attributes['teacher_id'] !== $locked->teacher_id) {
                $this->assertTeacherActive((int) $attributes['teacher_id']);
            }
            if (array_key_exists('capacity', $attributes)) {
                $enrolled = $locked->activeEnrollments()->count();
                if ((int) $attributes['capacity'] < $enrolled) {
                    throw new ConflictException(
                        "The capacity cannot be lower than the {$enrolled} students already enrolled.",
                        'capacity_below_enrollments',
                        ['group_id' => $locked->id],
                    );
                }
            }

            $previousTeacherId = $locked->teacher_id;
            $locked->fill($attributes)->save();
            if ($locked->teacher_id !== $previousTeacherId) {
                $this->chat->replaceGroupTeacher($locked, $previousTeacherId);
            }

            return $locked;
        });
    }

    /**
     * Only a group nobody ever joined can be deleted. Others are cancelled or completed instead.
     */
    public function delete(Group $group): void
    {
        DB::transaction(function () use ($group): void {
            $locked = Group::query()->lockForUpdate()->findOrFail($group->id);
            if ($locked->enrollments()->exists()) {
                throw new ResourceInUseException(['group_id' => $group->id], 'A group with enrollments cannot be deleted. Cancel or complete it instead.');
            }
            $locked->delete();
        });
    }

    private function assertCourseOpen(int $courseId): void
    {
        if (! Course::query()->whereKey($courseId)->where('is_active', true)->exists()) {
            throw new ConflictException('New groups can only run an active course.', 'course_inactive', ['course_id' => $courseId]);
        }
    }

    private function assertTeacherActive(int $teacherId): void
    {
        if (! Teacher::query()->whereKey($teacherId)->where('is_active', true)->exists()) {
            throw new ConflictException('The teacher is inactive and cannot take a group.', 'teacher_inactive', ['teacher_id' => $teacherId]);
        }
    }
}
