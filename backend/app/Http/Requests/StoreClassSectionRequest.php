<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use stdClass;

class StoreClassSectionRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'grade_level_id' => ['bail', 'required', 'integer:strict', 'min:1'],
            'section_code' => ['bail', 'required', 'string', 'max:50'],
            'name_ar' => ['bail', 'required', 'string', 'max:100'],
            'name_en' => ['bail', 'nullable', 'string', 'max:100'],
            'capacity' => ['bail', 'nullable', 'integer:strict', 'between:1,32767'],
            'room_number' => ['bail', 'nullable', 'string', 'max:50'],
            'room_id' => ['bail', 'nullable', 'integer:strict', 'min:1'],
            'gender' => ['bail', 'nullable', 'string', Rule::in(['boys', 'girls', 'mixed'])],
        ];
    }

    public function validationData(): array
    {
        $mediaType = strtolower(trim(explode(';', (string) $this->header('Content-Type'), 2)[0]));
        abort_unless($mediaType === 'application/json', 415, 'Content-Type must be application/json.');

        $body = json_decode($this->getContent());
        $data = $body instanceof stdClass ? get_object_vars($body) : [];
        if ($this->query->count() !== 0 || $data === [] || array_diff_key($data, $this->rules()) !== []) {
            throw ValidationException::withMessages(['payload' => 'Supply an object containing only class section fields.']);
        }

        foreach (['section_code', 'name_ar', 'name_en', 'room_number'] as $field) {
            if (is_string($data[$field] ?? null)) {
                if (str_contains($data[$field], "\0")) {
                    throw ValidationException::withMessages([$field => 'Null characters are not allowed.']);
                }
                $data[$field] = Str::trim($data[$field]);
            }
        }
        foreach (['name_en', 'room_number'] as $field) {
            if (($data[$field] ?? null) === '') {
                $data[$field] = null;
            }
        }
        // Laravel skips non-implicit rules for blank strings. Only JSON null can clear these fields.
        foreach (['capacity', 'gender'] as $field) {
            if (is_string($data[$field] ?? null) && trim($data[$field]) === '') {
                throw ValidationException::withMessages([$field => 'Supply a valid value or null.']);
            }
        }

        return $data;
    }
}
