<?php

namespace App\Http\Requests;

class StoreGuardianRequest extends GuardianJsonRequest
{
    public function rules(): array
    {
        return [
            'name_ar' => ['bail', 'required', 'string', 'max:255'],
            'name_en' => ['bail', 'nullable', 'string', 'max:255'],
            'national_id' => ['bail', 'nullable', 'string', 'max:50'],
            'primary_phone' => ['bail', 'nullable', 'string', 'max:50'],
            'secondary_phone' => ['bail', 'nullable', 'string', 'max:50'],
            'email' => ['bail', 'nullable', 'string', 'max:255', 'email:rfc'],
            'occupation' => ['bail', 'nullable', 'string', 'max:150'],
            'address' => ['bail', 'nullable', 'string'],
        ];
    }
}
