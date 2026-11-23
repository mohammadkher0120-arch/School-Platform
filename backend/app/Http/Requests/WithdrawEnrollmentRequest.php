<?php

namespace App\Http\Requests;

class WithdrawEnrollmentRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'end_date' => ['bail', 'required', 'string', 'regex:/\A(?!0000)[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', 'date_format:Y-m-d'],
            'notes' => ['bail', 'nullable', 'string', 'max:1000'],
        ];
    }

    public function notes(): ?string
    {
        $notes = $this->validated('notes');

        return $notes === null || trim($notes) === '' ? null : trim($notes);
    }
}
