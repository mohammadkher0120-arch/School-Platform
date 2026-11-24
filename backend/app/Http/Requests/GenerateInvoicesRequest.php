<?php

namespace App\Http\Requests;

use Illuminate\Validation\Validator;

class GenerateInvoicesRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        $date = ['bail', 'string', 'regex:/\\A(?!0000)[0-9]{4}-[0-9]{2}-[0-9]{2}\\z/', 'date_format:Y-m-d'];

        return [
            'student_id' => ['bail', 'nullable', 'integer:strict', 'min:1'],
            'class_section_id' => ['bail', 'nullable', 'integer:strict', 'min:1'],
            'grade_level_id' => ['bail', 'nullable', 'integer:strict', 'min:1'],
            'fee_period' => ['bail', 'string', 'regex:/\\A[A-Za-z0-9_.-]{1,50}\\z/'],
            'issue_date' => ['nullable', ...$date],
            'due_date' => ['required', ...$date],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $data = $validator->getData();
            $scopes = array_filter([$data['student_id'] ?? null, $data['class_section_id'] ?? null, $data['grade_level_id'] ?? null], fn ($value): bool => $value !== null);
            if (count($scopes) !== 1) {
                $validator->errors()->add('student_id', 'Name exactly one of student_id, class_section_id and grade_level_id.');
            }
            if (($data['issue_date'] ?? null) !== null && $data['due_date'] < $data['issue_date']) {
                $validator->errors()->add('due_date', 'The due date must be on or after the issue date.');
            }
        }];
    }
}
