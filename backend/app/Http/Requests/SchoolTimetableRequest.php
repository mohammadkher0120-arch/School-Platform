<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use stdClass;

abstract class SchoolTimetableRequest extends FormRequest
{
    public function validationData(): array
    {
        $mediaType = strtolower(trim(explode(';', (string) $this->header('Content-Type'), 2)[0]));
        abort_unless($mediaType === 'application/json', 415);

        $body = json_decode($this->getContent());
        $data = $body instanceof stdClass ? get_object_vars($body) : [];
        if ($data === [] || (string) $this->server->get('QUERY_STRING', '') !== '' || array_diff_key($data, $this->rules()) !== []) {
            throw ValidationException::withMessages(['payload' => 'Supply a JSON object containing only allowed fields.']);
        }

        return $data;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            // Valid string values are clock times and contain no quotes.
            $data = $validator->getData();
            $quotes = 2 * (count($data) + count(array_filter($data, is_string(...))));
            if ($validator->errors()->isEmpty() && substr_count($this->getContent(), '"') !== $quotes) {
                $validator->errors()->add('payload', 'Supply each field exactly once.');
            }
        }];
    }
}
