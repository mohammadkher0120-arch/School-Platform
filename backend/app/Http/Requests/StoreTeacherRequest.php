<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use stdClass;

class StoreTeacherRequest extends FormRequest
{
    public function rules(): array
    {
        $date = ['bail', 'nullable', 'string', 'regex:/\A(?!0000)[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', 'date_format:Y-m-d'];

        return [
            'employee_number' => ['bail', 'required', 'string', 'max:50'],
            'national_id' => ['bail', 'nullable', 'string', 'max:50'],
            'name_ar' => ['bail', 'required', 'string', 'max:255'],
            'name_en' => ['bail', 'nullable', 'string', 'max:255'],
            'specialization' => ['bail', 'nullable', 'string', 'max:150'],
            'qualification' => ['bail', 'nullable', 'string', 'max:150'],
            'hire_date' => $date,
            'gender' => ['bail', 'nullable', 'string', Rule::in(['male', 'female'])],
            'birth_date' => $date,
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
            throw ValidationException::withMessages(['payload' => 'Supply a JSON object containing only allowed teacher fields.']);
        }

        // Each colon outside a JSON string introduces one object member, including discarded duplicate keys.
        $stringPattern = <<<'REGEX'
            ~"(?:[^"\\]++|\\.)*"~s
            REGEX;
        $members = preg_replace($stringPattern, '""', $content);
        if ($members === null || substr_count($members, ':') !== count($data)) {
            throw ValidationException::withMessages(['payload' => 'Supply each teacher field exactly once, using scalar values or null.']);
        }

        foreach ($data as $field => $value) {
            if (! is_string($value)) {
                continue;
            }
            if (str_contains($value, "\0")) {
                throw ValidationException::withMessages([$field => 'Null characters are not allowed.']);
            }
            if (Str::trim($value) === '') {
                throw ValidationException::withMessages([$field => 'Supply a valid value or null for optional fields.']);
            }
            if (! in_array($field, ['gender', 'hire_date', 'birth_date'], true)) {
                $data[$field] = Str::trim($value);
            }
        }

        return $data;
    }
}
