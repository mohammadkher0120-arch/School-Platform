<?php

namespace App\Http\Requests;

class UpdateStudentRequest extends StoreStudentRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['student_number']);

        return array_map(fn (array $rules): array => ['sometimes', ...$rules], $rules);
    }
}
