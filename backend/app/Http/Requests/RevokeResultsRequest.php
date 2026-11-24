<?php

namespace App\Http\Requests;

class RevokeResultsRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return ['reason' => ['bail', 'required', 'string', 'min:3', 'max:500']];
    }

    protected function trimmedFields(): array
    {
        return ['reason'];
    }
}
