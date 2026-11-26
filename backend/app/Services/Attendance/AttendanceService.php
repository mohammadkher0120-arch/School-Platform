<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\GroupStatus;
use App\Exceptions\ConflictException;
use App\Exceptions\CorrectionRequiredException;
use App\Exceptions\StudentNotEnrolledException;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\Group;
use App\Models\GroupSession;
use App\Models\User;
use App\Services\Groups\GroupRoster;
use App\Services\Groups\RosterEntry;
use App\Services\Notifications\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sessions and attendance. A recorded status never changes silently: the bulk save only adds records, and a change
 * goes through correct(), which writes the old and new status with a reason to the append-only history.
 */
final class AttendanceService
{
    public function __construct(
        private readonly GroupRoster $roster,
        private readonly Notifier $notifier,
    ) {}

    /**
     * @return Collection<int, GroupSession>
     */
    public function sessions(Group $group, ?int $studentId): Collection
    {
        return $group->sessions()
            ->withCount('records')
            ->when($studentId !== null, fn ($query) => $query->with(['records' => fn ($own) => $own->where('student_id', $studentId)]))
            ->orderByDesc('session_date')
            ->get();
    }

    /**
     * @param  array{session_date: string, topic?: string|null}  $attributes
     */
    public function createSession(Group $group, User $author, array $attributes): GroupSession
    {
        $date = CarbonImmutable::parse($attributes['session_date']);
        $context = ['group_id' => $group->id];
        if ($group->status === GroupStatus::Cancelled) {
            throw new ConflictException('A cancelled group has no sessions.', 'group_cancelled', $context);
        }
        if ($date->lessThan($group->start_date) || $date->greaterThan($group->end_date)) {
            throw new ConflictException('The session date must fall within the group dates.', 'session_outside_group_dates', $context);
        }
        if ($group->sessions()->whereDate('session_date', $date)->exists()) {
            throw new ConflictException('The group already has a session on that date.', 'session_exists', $context);
        }

        $session = new GroupSession($attributes);
        $session->group_id = $group->id;
        $session->created_by = $author->id;
        $session->save();

        return $session;
    }

    /**
     * @return list<RosterEntry>
     */
    public function roster(GroupSession $session, ?int $studentId): array
    {
        return $this->roster->build($session->group, $session->records()->get(), $studentId);
    }

    /**
     * Record attendance for the students who have none yet in this session. Re-sending a recorded status is accepted
     * and may update its note; sending a different status is refused with correction_required.
     *
     * @param  list<array{student_id: int, status: string, note?: string|null}>  $entries
     * @return list<int> the students newly recorded as absent
     */
    public function record(GroupSession $session, array $entries): array
    {
        $absent = DB::transaction(function () use ($session, $entries): array {
            $locked = GroupSession::query()->with('group')->lockForUpdate()->findOrFail($session->id);
            $enrolled = $locked->group->activeEnrollments()->pluck('student_id')->map(static fn ($id): int => (int) $id)->all();
            $existing = $locked->records()->get()->keyBy('student_id');
            $absent = [];

            foreach ($entries as $entry) {
                $studentId = (int) $entry['student_id'];
                $context = ['session_id' => $locked->id, 'student_id' => $studentId];
                $status = AttendanceStatus::from($entry['status']);
                $record = $existing->get($studentId);

                if ($record !== null) {
                    if ($record->status !== $status) {
                        throw new CorrectionRequiredException($context);
                    }
                    if (array_key_exists('note', $entry)) {
                        $record->note = $entry['note'];
                        $record->save();
                    }

                    continue;
                }
                if (! in_array($studentId, $enrolled, true)) {
                    throw new StudentNotEnrolledException($context);
                }
                AttendanceRecord::query()->create([
                    'session_id' => $locked->id,
                    'student_id' => $studentId,
                    'status' => $status,
                    'note' => $entry['note'] ?? null,
                ]);
                if ($status === AttendanceStatus::Absent) {
                    $absent[] = $studentId;
                }
            }

            return $absent;
        });
        $this->notifier->markedAbsent($session, $absent);

        return $absent;
    }

    public function correct(AttendanceRecord $record, User $corrector, AttendanceStatus $status, string $reason): AttendanceRecord
    {
        return DB::transaction(function () use ($record, $corrector, $status, $reason): AttendanceRecord {
            $locked = AttendanceRecord::query()->lockForUpdate()->findOrFail($record->id);
            if ($locked->status === $status) {
                throw new ConflictException('The new status is the same as the recorded one.', 'correction_unchanged', ['attendance_record_id' => $locked->id]);
            }
            AttendanceCorrection::query()->create([
                'attendance_record_id' => $locked->id,
                'old_status' => $locked->status->value,
                'new_status' => $status->value,
                'reason' => $reason,
                'corrected_by' => $corrector->id,
            ]);
            $locked->status = $status;
            $locked->save();

            return $locked;
        });
    }

    /**
     * @return Collection<int, AttendanceCorrection>
     */
    public function corrections(AttendanceRecord $record): Collection
    {
        return $record->corrections()->with('corrector:id,name')->orderByDesc('id')->get();
    }
}
