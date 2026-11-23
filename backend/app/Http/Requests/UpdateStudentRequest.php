<?php

namespace App\Http\Requests;

use App\Models\Student;
use Illuminate\Validation\Rule;

class UpdateStudentRequest extends StoreStudentRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['student_number']);
        $rules['status'] = ['bail', 'string', Rule::in(Student::STATUSES)];

        return array_map(fn (array $rules): array => ['sometimes', ...$rules], $rules);
    }
}
