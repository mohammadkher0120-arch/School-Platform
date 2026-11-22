<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class StoreAcademicYearRequest extends FormRequest
{
    public function rules(): array
    {
        $date = ['bail', 'required', 'string', 'regex:/\A(?!0000)[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', 'date_format:Y-m-d'];

        return [
            'name' => ['bail', 'required', 'string', 'max:100', 'not_regex:/\x00/'],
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
            throw ValidationException::withMessages(['payload' => 'Supply an object containing only academic year fields.']);
        }

        if (is_string($data['name'] ?? null) && ! str_contains($data['name'], "\0")) {
            $data['name'] = Str::trim($data['name']);
        }

        return $data;
    }
}
