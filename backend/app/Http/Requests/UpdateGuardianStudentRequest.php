<?php

namespace App\Http\Requests;

use App\Models\Guardian;
use Illuminate\Validation\Rule;

class UpdateGuardianStudentRequest extends GuardianJsonRequest
{
    public function rules(): array
    {
        return [
            'relationship_type' => ['bail', 'sometimes', 'string', Rule::in(Guardian::RELATIONSHIP_TYPES)],
            'is_primary_contact' => ['bail', 'sometimes', 'boolean:strict'],
            'is_emergency_contact' => ['bail', 'sometimes', 'boolean:strict'],
            'has_custody' => ['bail', 'sometimes', 'boolean:strict'],
            'can_pickup' => ['bail', 'sometimes', 'boolean:strict'],
            'is_active' => ['bail', 'sometimes', 'boolean:strict'],
        ];
    }
}
