<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AttendanceRecord;
use App\Models\User;
use App\Services\Access\AccessScope;
use Illuminate\Auth\Access\Response;

final class AttendanceRecordPolicy
{
    public function __construct(
        private readonly GroupPolicy $groups,
        private readonly AccessScope $scope,
    ) {}

    public function update(User $user, AttendanceRecord $record): Response
    {
        return $this->groups->manageAttendance($user, $record->session->group);
    }

    /** The history of a record: whoever runs the group, or the student it belongs to. */
    public function viewCorrections(User $user, AttendanceRecord $record): Response
    {
        if ($user->hasPermission('attendance.view') && $this->scope->studentId($user) === $record->student_id) {
            return Response::allow();
        }

        return $this->groups->runner($user, $record->session->group, 'attendance.view');
    }
}
