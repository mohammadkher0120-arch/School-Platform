<?php

namespace App\Services\Notifications;

use App\Models\Guardian;
use App\Notifications\GuardianNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

/**
 * Finds the guardians of a student and notifies each of them once per event.
 */
class GuardianNotifier
{
    /**
     * Active guardians with an active link to the student.
     *
     * @return Collection<int, Guardian>
     */
    public function guardiansOf(int $studentId): Collection
    {
        return Guardian::query()->join('public.guardian_student as link', 'link.guardian_id', '=', 'public.guardians.id')
            ->where('link.student_id', $studentId)->where('link.is_active', true)->where('public.guardians.is_active', true)
            ->orderBy('public.guardians.id')->get('public.guardians.*');
    }

    /**
     * @param  callable(): GuardianNotification  $notification  Builds the notification for one guardian
     * @return int How many guardians were notified
     */
    public function notifyGuardiansOf(int $studentId, callable $notification): int
    {
        $sent = 0;
        foreach ($this->guardiansOf($studentId) as $guardian) {
            $sent += $this->send($guardian, $notification()) ? 1 : 0;
        }

        return $sent;
    }

    /**
     * @return bool False when the guardian already has this notification
     */
    public function send(Guardian $guardian, GuardianNotification $notification): bool
    {
        $known = DatabaseNotification::query()->where('notifiable_type', $guardian->getMorphClass())->where('notifiable_id', $guardian->getKey())
            ->whereRaw("data ->> 'dedupe_key' = ?", [$notification->dedupeKey()])->exists();
        if ($known) {
            return false;
        }

        try {
            $guardian->notify($notification);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }
}
