<?php

namespace App\Http\Requests;

/**
 * Links a person record (teacher or guardian) to the user account used for portal sign-in.
 */
class LinkUserRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'user_id' => ['bail', 'required', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'],
        ];
    }
}
