<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class StoreAcademicTermRequest extends FormRequest
{
    public function rules(): array
    {
        $name = ['string', 'max:100', 'not_regex:/\x00/'];
        $date = ['bail', 'required', 'string', 'regex:/\A(?!0000)[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', 'date_format:Y-m-d'];

        return [
            'name_ar' => ['bail', 'required', ...$name],
            'name_en' => ['bail', 'nullable', ...$name],
            'term_order' => ['bail', 'required', 'integer:strict', 'between:1,32767'],
            'start_date' => $date,
            'end_date' => $date,
        ];
    }

    public function validationData(): array
    {
        $mediaType = strtolower(trim(explode(';', (string) $this->header('Content-Type'), 2)[0]));
        abort_unless($mediaType === 'application/json', 415, 'Content-Type must be application/json.');

        $body = json_decode($this->getContent());
        $data = $body instanceof stdClass ? get_object_vars($body) : [];

        if ($this->query->count() !== 0 || $data === [] || array_diff_key($data, $this->rules()) !== []) {
            throw ValidationException::withMessages(['payload' => 'Supply an object containing only academic term fields.']);
        }

        foreach (['name_ar', 'name_en'] as $field) {
            if (is_string($data[$field] ?? null) && ! str_contains($data[$field], "\0")) {
                $data[$field] = Str::trim($data[$field]);
            }
        }
        if (($data['name_en'] ?? null) === '') {
            $data['name_en'] = null;
        }

        return $data;
    }
}
