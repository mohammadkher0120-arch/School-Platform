<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class StoreSubjectRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'code' => ['bail', 'required', 'string', 'max:50'],
            'name_ar' => ['bail', 'required', 'string', 'max:150'],
            'name_en' => ['bail', 'nullable', 'string', 'max:150'],
            'is_active' => ['sometimes', 'required', 'boolean:strict'],
        ];
    }

    public function validationData(): array
    {
        $mediaType = strtolower(trim(explode(';', (string) $this->header('Content-Type'), 2)[0]));
        abort_unless($mediaType === 'application/json', 415);

        $content = $this->getContent();
        $body = json_decode($content);
        $data = $body instanceof stdClass ? get_object_vars($body) : [];
        if ((string) $this->server->get('QUERY_STRING', '') !== '' || $data === [] || array_diff_key($data, $this->rules()) !== []) {
            throw ValidationException::withMessages(['payload' => 'Supply a JSON object containing only allowed subject fields.']);
        }

        // Count object members outside string literals to detect duplicate keys discarded by json_decode.
        $stringPattern = <<<'REGEX'
            ~"(?:[^"\\]++|\\.)*"~s
            REGEX;
        $members = preg_replace($stringPattern, '""', $content);
        if ($members === null || substr_count($members, ':') !== count($data)) {
            throw ValidationException::withMessages(['payload' => 'Supply each subject field once, using scalar values or null.']);
        }

        foreach (['code', 'name_ar', 'name_en'] as $field) {
            if (! is_string($data[$field] ?? null)) {
                continue;
            }
            if (str_contains($data[$field], "\0")) {
                throw ValidationException::withMessages([$field => 'Null characters are not allowed.']);
            }
            $data[$field] = Str::trim($data[$field]);
            if ($data[$field] === '') {
                throw ValidationException::withMessages([$field => 'Supply a valid value or null for the optional name.']);
            }
        }

        return $data;
    }
}
