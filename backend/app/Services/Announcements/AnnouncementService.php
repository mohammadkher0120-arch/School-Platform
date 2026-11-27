<?php

declare(strict_types=1);

namespace App\Services\Announcements;

use App\Enums\EnrollmentStatus;
use App\Models\Announcement;
use App\Models\Group;
use App\Models\Student;
use App\Models\User;
use App\Services\Access\AccessScope;
use App\Services\Notifications\Notifier;
use App\Support\Keyset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Announcements: the administration speaks to the whole institute or to a group, a teacher to their own groups.
 * Everyone reads the institute's announcements and those of the groups they may open; pinned ones come first.
 */
final class AnnouncementService
{
    public function __construct(
        private readonly AccessScope $scope,
        private readonly Notifier $notifier,
    ) {}

    /**
     * @param  array{after_id: int|null, group_id: string|null}  $filters
     * @return Collection<int, Announcement>
     */
    public function list(User $user, array $filters): Collection
    {
        $visible = $this->scope->visibleGroups($user)->select('id');
        $query = Announcement::query()
            ->with(['group:id,name', 'author:id,name'])
            ->where(fn (Builder $q) => $q->whereNull('group_id')->orWhereIn('group_id', $visible))
            ->when($filters['group_id'] !== null, fn (Builder $q) => $q->where('group_id', (int) $filters['group_id']));
        Keyset::apply($query, $filters['after_id'], 'announcements', ['is_pinned' => 'desc', 'id' => 'desc']);

        return $query->get();
    }

    /**
     * @param  array{title: string, body: string, group_id?: int|null, is_pinned?: bool}  $attributes
     */
    public function create(User $author, array $attributes): Announcement
    {
        $groupId = isset($attributes['group_id']) ? (int) $attributes['group_id'] : null;
        $this->assertAudience($author, $groupId);
        $announcement = new Announcement($attributes + ['group_id' => $groupId]);
        $announcement->created_by = $author->id;
        $announcement->save();
        $this->notifier->announcement($announcement, $this->audience($announcement));

        return $announcement->load(['group:id,name', 'author:id,name']);
    }

    /**
     * @param  array{title?: string, body?: string, is_pinned?: bool}  $attributes
     */
    public function update(Announcement $announcement, array $attributes): Announcement
    {
        $announcement->fill($attributes)->save();

        return $announcement->load(['group:id,name', 'author:id,name']);
    }

    public function delete(Announcement $announcement): void
    {
        $announcement->delete();
    }

    /** Whether the account may change this announcement: its author or the administration. */
    public function canManage(User $user, Announcement $announcement): bool
    {
        return $announcement->created_by === $user->id || $this->scope->managesAllGroups($user);
    }

    private function assertAudience(User $author, ?int $groupId): void
    {
        if ($groupId === null) {
            if (! $this->scope->managesAllGroups($author)) {
                throw ValidationException::withMessages(['group_id' => 'Choose one of your groups.']);
            }

            return;
        }
        $group = Group::query()->find($groupId);
        if ($group === null || ! $this->scope->canRunGroup($author, $group)) {
            throw ValidationException::withMessages(['group_id' => 'Choose a group you teach.']);
        }
    }

    /**
     * Who hears of it: every active account (institute-wide), or the group's teacher and its actively enrolled
     * students with a login. Never the author.
     *
     * @return list<int>
     */
    private function audience(Announcement $announcement): array
    {
        if ($announcement->group_id === null) {
            $ids = User::query()->where('is_active', true)->pluck('id');
        } else {
            $group = Group::query()->with('teacher:id,user_id')->findOrFail($announcement->group_id);
            $ids = Student::query()->whereNotNull('user_id')
                ->whereHas('enrollments', fn (Builder $q) => $q->where('group_id', $group->id)->where('status', EnrollmentStatus::Active->value))
                ->pluck('user_id')
                ->push($group->teacher->user_id);
        }

        return $ids->filter()->map(static fn ($id): int => (int) $id)->reject(fn (int $id): bool => $id === $announcement->created_by)->unique()->values()->all();
    }
}
