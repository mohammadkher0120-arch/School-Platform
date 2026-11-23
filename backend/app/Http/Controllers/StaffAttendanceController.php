<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Requests\StaffAttendanceRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Daily attendance of teachers and non-teaching staff. A record names a teacher or a staff member, never both.
 */
class StaffAttendanceController extends Controller
{
    use RespondsWithJson;

    public function index(Request $request, string $date): JsonResponse
    {
        $filters = $this->listQuery($request, ['kind' => ['teacher', 'staff'], 'status' => StaffAttendanceRequest::STATUSES]);
        $date = $this->date($date, allowFuture: true);
        $query = DB::table('public.staff_attendance_records')->where('attendance_date', $date)->orderBy('id')->limit(self::PAGE_SIZE + 1);
        if ($filters['after_id'] !== null) {
            $query->where('id', '>', $filters['after_id']);
        }
        if ($filters['kind'] !== null) {
            $filters['kind'] === 'teacher' ? $query->whereNotNull('teacher_id') : $query->whereNotNull('staff_member_id');
        }
        if ($filters['status'] !== null) {
            $query->where('status', $filters['status']);
        }

        return $this->page($query->get(), $this->present(...));
    }

    public function store(StaffAttendanceRequest $request, string $date): JsonResponse
    {
        $date = $this->date($date);
        $records = $request->validated('records');
        $actor = $request->user('web')->getAuthIdentifier();
        $created = DB::transaction(function () use ($records, $date, $actor): array {
            $teacherIds = array_values(array_filter(array_column($records, 'teacher_id')));
            $memberIds = array_values(array_filter(array_column($records, 'staff_member_id')));
            $this->requireActive('teachers', $teacherIds, 'teacher_id');
            $this->requireActive('staff_members', $memberIds, 'staff_member_id');

            $rows = array_map(static fn (array $row): array => [
                'teacher_id' => $row['teacher_id'] ?? null, 'staff_member_id' => $row['staff_member_id'] ?? null, 'attendance_date' => $date,
                'status' => $row['status'], 'check_in' => $row['check_in'] ?? null, 'check_out' => $row['check_out'] ?? null,
                'notes' => $row['notes'] ?? null, 'recorded_by_user_id' => $actor,
            ], $records);
            DB::table('public.staff_attendance_records')->insert($rows);

            return DB::table('public.staff_attendance_records')->where('attendance_date', $date)
                ->where(fn ($query) => $query->whereIn('teacher_id', $teacherIds)->orWhereIn('staff_member_id', $memberIds))->orderBy('id')->get()->all();
        });

        return $this->respond(array_map($this->present(...), $created), 201);
    }

    public function update(StaffAttendanceRequest $request, string $date, string $record): JsonResponse
    {
        $date = $this->date($date);
        $id = $this->identifier($record);
        $attributes = $request->validated();
        $row = DB::transaction(function () use ($date, $id, $attributes): object {
            $row = DB::table('public.staff_attendance_records')->where('attendance_date', $date)->lockForUpdate()->find($id);
            abort_if($row === null, 404);
            if ($attributes !== []) {
                DB::table('public.staff_attendance_records')->where('id', $id)->update([...$attributes, 'updated_at' => now()]);
            }

            return DB::table('public.staff_attendance_records')->find($id);
        });

        return $this->respond($this->present($row));
    }

    /**
     * Every named person must exist, not be archived and be active.
     *
     * @param  list<int>  $ids
     */
    private function requireActive(string $table, array $ids, string $field): void
    {
        if ($ids === []) {
            return;
        }
        $query = DB::table('public.'.$table)->whereIn('id', $ids)->where('is_active', true)->whereNull('deleted_at');
        if ($query->lockForUpdate()->pluck('id')->count() !== count($ids)) {
            throw ValidationException::withMessages([$field => 'Every person must exist and be active.']);
        }
    }

    private function date(string $date, bool $allowFuture = false): string
    {
        if (! preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $date, $parts) || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw ValidationException::withMessages(['date' => 'Supply a valid date in YYYY-MM-DD format.']);
        }
        if (! $allowFuture && $date > CarbonImmutable::now()->toDateString()) {
            throw ValidationException::withMessages(['date' => 'Attendance cannot be recorded for a future date.']);
        }

        return $date;
    }

    private function present(object $row): array
    {
        return [
            'id' => (string) $row->id,
            'teacher_id' => $row->teacher_id === null ? null : (string) $row->teacher_id,
            'staff_member_id' => $row->staff_member_id === null ? null : (string) $row->staff_member_id,
            'attendance_date' => $row->attendance_date,
            'status' => $row->status,
            'check_in' => $row->check_in === null ? null : substr($row->check_in, 0, 5),
            'check_out' => $row->check_out === null ? null : substr($row->check_out, 0, 5),
            'notes' => $row->notes,
        ];
    }
}
