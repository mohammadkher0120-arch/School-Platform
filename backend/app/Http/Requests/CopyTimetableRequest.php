<?php

namespace App\Http\Requests;

class CopyTimetableRequest extends StrictJsonRequest
{
    private const ID = ['bail', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'];

    public function rules(): array
    {
        return [
            'source_term_id' => ['required', ...self::ID],
            'class_section_ids' => ['bail', 'nullable', 'array', 'list', 'min:1', 'max:200'],
            'class_section_ids.*' => ['required', ...self::ID, 'distinct'],
            'keep_rooms' => ['bail', 'boolean:strict'],
        ];
    }
}
