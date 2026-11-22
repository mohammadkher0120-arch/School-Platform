<?php

namespace App\Http\Requests;

use App\Models\Guardian;
use Closure;

class StoreGuardianStudentRequest extends GuardianJsonRequest
{
    public function rules(): array
    {
        return [
            'student_id' => ['bail', 'required', 'string', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! Guardian::isValidIdentifier($value)) {
                    $fail('The student identifier must be a positive decimal string within the bigint range.');
                }
            }],
            'relationship_type' => ['bail', 'required', 'string', 'max:50'],
            'is_primary_contact' => ['sometimes', 'bail', 'required', 'boolean:strict'],
            'is_emergency_contact' => ['sometimes', 'bail', 'required', 'boolean:strict'],
        ];
    }
}
