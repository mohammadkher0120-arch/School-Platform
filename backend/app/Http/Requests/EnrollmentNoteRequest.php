<?php

namespace App\Http\Requests;

class EnrollmentNoteRequest extends StrictJsonRequest
{
    protected function allowsEmptyPayload(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'notes' => ['bail', 'nullable', 'string', 'max:1000'],
        ];
    }

    public function notes(): ?string
    {
        $notes = $this->validated('notes');

        return $notes === null || trim($notes) === '' ? null : trim($notes);
    }
}
