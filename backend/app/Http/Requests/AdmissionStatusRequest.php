<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class AdmissionStatusRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'status' => ['bail', 'required', 'string', Rule::in(['under_review', 'accepted', 'rejected', 'withdrawn'])],
            'notes' => ['bail', 'nullable', 'string', 'max:2000'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['notes'];
    }
}
