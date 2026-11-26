<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Models\User;
use App\Models\UserNotification;
use App\Support\Keyset;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class NotificationService
{
    /**
     * @param  array{after_id: int|null, unread: string|null}  $filters
     * @return Collection<int, UserNotification>
     */
    public function list(User $user, array $filters): Collection
    {
        $query = UserNotification::query()->where('user_id', $user->id)
            ->when($filters['unread'] === 'true', fn ($q) => $q->whereNull('read_at'));
        Keyset::apply($query, $filters['after_id'], 'notifications', ['id' => 'desc']);

        return $query->get();
    }

    public function unreadCount(User $user): int
    {
        return UserNotification::query()->where('user_id', $user->id)->whereNull('read_at')->count();
    }

    public function markRead(UserNotification $notification): UserNotification
    {
        if ($notification->read_at === null) {
            $notification->read_at = CarbonImmutable::now();
            $notification->save();
        }

        return $notification;
    }

    public function markAllRead(User $user): int
    {
        return UserNotification::query()->where('user_id', $user->id)->whereNull('read_at')->update(['read_at' => CarbonImmutable::now()]);
    }
}
