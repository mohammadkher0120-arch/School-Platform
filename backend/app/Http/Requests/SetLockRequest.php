<?php

namespace App\Http\Requests;

class SetLockRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return ['is_locked' => ['bail', 'required', 'boolean:strict']];
    }
}
