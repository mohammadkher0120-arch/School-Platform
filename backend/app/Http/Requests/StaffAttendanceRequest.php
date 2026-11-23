<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Bulk creation (POST) of staff attendance records, or one record correction (PATCH).
 */
class StaffAttendanceRequest extends StrictJsonRequest
{
    public const STATUSES = ['present', 'absent', 'late', 'excused', 'on_leave'];

    public function rules(): array
    {
        $time = ['bail', 'nullable', 'string', 'date_format:H:i'];
        $status = ['bail', 'required', 'string', Rule::in(self::STATUSES)];
        if ($this->isMethod('PATCH')) {
            return [
                'status' => ['sometimes', ...$status],
                'check_in' => ['sometimes', ...$time],
                'check_out' => ['sometimes', ...$time],
                'notes' => ['sometimes', 'bail', 'nullable', 'string', 'max:500'],
            ];
        }

        return [
            'records' => ['bail', 'required', 'array', 'list', 'min:1', 'max:500'],
            'records.*' => ['bail', 'array:teacher_id,staff_member_id,status,check_in,check_out,notes'],
            'records.*.teacher_id' => ['bail', 'nullable', 'integer:strict', 'min:1'],
            'records.*.staff_member_id' => ['bail', 'nullable', 'integer:strict', 'min:1'],
            'records.*.status' => $status,
            'records.*.check_in' => $time,
            'records.*.check_out' => $time,
            'records.*.notes' => ['bail', 'nullable', 'string', 'max:500'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->isMethod('PATCH')) {
                return;
            }
            $seen = [];
            foreach ($validator->getData()['records'] as $index => $row) {
                $teacher = $row['teacher_id'] ?? null;
                $member = $row['staff_member_id'] ?? null;
                if (($teacher === null) === ($member === null)) {
                    $validator->errors()->add("records.$index", 'Name exactly one of teacher_id and staff_member_id.');

                    continue;
                }
                $key = $teacher !== null ? "t$teacher" : "s$member";
                if (isset($seen[$key])) {
                    $validator->errors()->add("records.$index", 'Each person may appear once per request.');
                }
                $seen[$key] = true;
            }
        }];
    }
}
