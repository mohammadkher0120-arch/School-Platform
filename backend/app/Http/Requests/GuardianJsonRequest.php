<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

abstract class GuardianJsonRequest extends FormRequest
{
    public function validationData(): array
    {
        $mediaType = strtolower(trim(explode(';', (string) $this->header('Content-Type'), 2)[0]));
        abort_unless($mediaType === 'application/json', 415);

        $content = $this->getContent();
        $body = json_decode($content);
        $data = $body instanceof stdClass ? get_object_vars($body) : [];
        if ((string) $this->server->get('QUERY_STRING', '') !== '' || $data === [] || array_diff_key($data, $this->rules()) !== []) {
            throw ValidationException::withMessages(['payload' => 'Supply a JSON object containing only allowed fields.']);
        }

        // Outside string literals, each colon in valid JSON introduces one object member.
        $stringPattern = <<<'REGEX'
            ~"(?:[^"\\]++|\\.)*"~s
            REGEX;
        $members = preg_replace($stringPattern, '""', $content);
        if ($members === null || substr_count($members, ':') !== count($data)) {
            throw ValidationException::withMessages(['payload' => 'Supply each field once, using scalar values or null.']);
        }

        foreach ($data as $field => $value) {
            if (! is_string($value)) {
                continue;
            }
            if (str_contains($value, "\0")) {
                throw ValidationException::withMessages([$field => 'Null characters are not allowed.']);
            }
            if ($field !== 'student_id') {
                $data[$field] = Str::trim($value);
            }
            if (trim($data[$field]) === '') {
                throw ValidationException::withMessages([$field => 'Supply a valid value or null for optional fields.']);
            }
        }

        return $data;
    }
}
