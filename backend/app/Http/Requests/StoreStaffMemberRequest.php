<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class StoreStaffMemberRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        $date = ['bail', 'nullable', 'string', 'regex:/\A(?!0000)[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', 'date_format:Y-m-d'];

        return [
            'employee_number' => ['bail', 'required', 'string', 'max:50'],
            'name_ar' => ['bail', 'required', 'string', 'max:255'],
            'name_en' => ['bail', 'nullable', 'string', 'max:255'],
            'national_id' => ['bail', 'nullable', 'string', 'max:50'],
            'gender' => ['bail', 'nullable', 'string', Rule::in(['male', 'female'])],
            'birth_date' => $date,
            'phone' => ['bail', 'nullable', 'string', 'max:50'],
            'email' => ['bail', 'nullable', 'string', 'max:255', 'email:rfc'],
            'hire_date' => $date,
            'department_id' => ['bail', 'nullable', 'integer:strict', 'min:1'],
            'position_id' => ['bail', 'nullable', 'integer:strict', 'min:1'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['employee_number', 'name_ar', 'name_en', 'national_id', 'phone', 'email'];
    }
}
