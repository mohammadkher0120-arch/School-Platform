<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use stdClass;

class StoreStudentRequest extends FormRequest
{
    public function rules(): array
    {
        $date = ['bail', 'nullable', 'string', 'regex:/\A(?!0000)[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', 'date_format:Y-m-d'];

        return [
            'student_number' => ['bail', 'required', 'string', 'max:50'],
            'name_ar' => ['bail', 'required', 'string', 'max:255'],
            'name_en' => ['bail', 'nullable', 'string', 'max:255'],
            'national_id' => ['bail', 'nullable', 'string', 'max:50'],
            'birth_place' => ['bail', 'nullable', 'string', 'max:150'],
            'nationality' => ['bail', 'nullable', 'string', 'max:100'],
            'gender' => ['bail', 'nullable', 'string', Rule::in(['male', 'female'])],
            'birth_date' => $date,
            'admission_date' => $date,
        ];
    }

    public function validationData(): array
    {
        $mediaType = strtolower(trim(explode(';', (string) $this->header('Content-Type'), 2)[0]));
        abort_unless($mediaType === 'application/json', 415);

        $body = json_decode($this->getContent());
        $data = $body instanceof stdClass ? get_object_vars($body) : [];
        if ((string) $this->server->get('QUERY_STRING', '') !== '' || $data === [] || array_diff_key($data, $this->rules()) !== []) {
            throw ValidationException::withMessages(['payload' => 'Supply an object containing only student profile fields.']);
        }

        foreach (['student_number', 'name_ar', 'name_en', 'national_id', 'birth_place', 'nationality'] as $field) {
            if (is_string($data[$field] ?? null)) {
                if (str_contains($data[$field], "\0")) {
                    throw ValidationException::withMessages([$field => 'Null characters are not allowed.']);
                }
                $data[$field] = Str::trim($data[$field]);
            }
        }
        if (($data['name_en'] ?? null) === '') {
            $data['name_en'] = null;
        }

        // Blank strings skip Laravel's non-implicit rules. These fields can only be cleared with JSON null.
        foreach (['gender', 'birth_date', 'admission_date', 'national_id', 'birth_place', 'nationality'] as $field) {
            if (is_string($data[$field] ?? null) && trim($data[$field]) === '') {
                throw ValidationException::withMessages([$field => 'Supply a valid value or null.']);
            }
        }

        return $data;
    }
}
