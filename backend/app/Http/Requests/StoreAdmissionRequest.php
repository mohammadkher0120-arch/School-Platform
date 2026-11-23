<?php

namespace App\Http\Requests;

use App\Models\Guardian;
use Illuminate\Validation\Rule;

class StoreAdmissionRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        $id = ['bail', 'required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'];

        return [
            'academic_year_id' => $id,
            'grade_level_id' => $id,
            'student_name_ar' => ['bail', 'required', 'string', 'max:255'],
            'student_name_en' => ['bail', 'nullable', 'string', 'max:255'],
            'gender' => ['bail', 'nullable', 'string', Rule::in(['male', 'female'])],
            'birth_date' => ['bail', 'nullable', 'string', 'regex:/\A(?!0000)[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', 'date_format:Y-m-d'],
            'birth_place' => ['bail', 'nullable', 'string', 'max:150'],
            'nationality' => ['bail', 'nullable', 'string', 'max:100'],
            'student_national_id' => ['bail', 'nullable', 'string', 'max:50'],
            'guardian_name_ar' => ['bail', 'required', 'string', 'max:255'],
            'guardian_name_en' => ['bail', 'nullable', 'string', 'max:255'],
            'guardian_national_id' => ['bail', 'nullable', 'string', 'max:50'],
            'guardian_phone' => ['bail', 'nullable', 'string', 'max:50'],
            'guardian_email' => ['bail', 'nullable', 'string', 'max:255', 'email:rfc'],
            'relationship_type' => ['bail', 'string', Rule::in(Guardian::RELATIONSHIP_TYPES)],
        ];
    }

    protected function trimmedFields(): array
    {
        return [
            'student_name_ar', 'student_name_en', 'birth_place', 'nationality', 'student_national_id',
            'guardian_name_ar', 'guardian_name_en', 'guardian_national_id', 'guardian_phone', 'guardian_email',
        ];
    }
}
