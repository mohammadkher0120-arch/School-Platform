<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use stdClass;

class StoreCurriculumSubjectRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'subject_id' => ['bail', 'required', 'integer:strict', 'min:1'],
            'weekly_periods' => ['sometimes', 'bail', 'nullable', 'integer:strict', 'between:1,32767'],
            'is_elective' => ['sometimes', 'required', 'boolean:strict'],
        ];
    }

    public function validationData(): array
    {
        $mediaType = strtolower(trim(explode(';', (string) $this->header('Content-Type'), 2)[0]));
        abort_unless($mediaType === 'application/json', 415);

        $body = json_decode($this->getContent());
        $data = $body instanceof stdClass ? get_object_vars($body) : [];
        if ((string) $this->server->get('QUERY_STRING', '') !== '' || $data === [] || array_diff_key($data, $this->rules()) !== []) {
            throw ValidationException::withMessages(['payload' => 'Supply a JSON object containing only allowed curriculum fields.']);
        }
        if (is_string($data['weekly_periods'] ?? null) && trim($data['weekly_periods']) === '') {
            throw ValidationException::withMessages(['weekly_periods' => 'Supply a positive integer or null.']);
        }

        return $data;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            // Valid values are integers, booleans or null. Only the field names contribute quotes.
            if ($validator->errors()->isEmpty() && substr_count($this->getContent(), '"') !== 2 * count($validator->getData())) {
                $validator->errors()->add('payload', 'Supply each curriculum field exactly once.');
            }
        }];
    }
}
