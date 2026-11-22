<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use stdClass;

class UpdateSchoolSettingsRequest extends FormRequest
{
    private const INVALID_PAYLOAD = 'The request must contain only supported school settings.';

    public function validationData(): array
    {
        $mediaType = strtolower(trim(explode(';', (string) $this->header('Content-Type'), 2)[0]));
        abort_unless($mediaType === 'application/json', 415, 'Content-Type must be application/json.');

        $json = $this->getContent();
        $body = json_decode($json);
        $key = config('school_settings.terms_count.key');

        if ($this->query->count() !== 0
            || ! ($body instanceof stdClass)
            || array_keys(get_object_vars($body)) !== ['data']
            || ! ($body->data instanceof stdClass)
            || array_keys(get_object_vars($body->data)) !== [$key]) {
            throw ValidationException::withMessages(['data' => self::INVALID_PAYLOAD]);
        }

        $value = $body->data->{$key};

        // A valid integer payload has exactly two quoted keys. Extra quotes indicate members discarded by json_decode.
        if (is_int($value) && substr_count($json, '"') !== 4) {
            throw ValidationException::withMessages(['data' => self::INVALID_PAYLOAD]);
        }

        return ['terms_count' => $value];
    }

    public function rules(): array
    {
        $definition = config('school_settings.terms_count');

        return [
            'terms_count' => ['bail', 'required', 'integer:strict', "between:{$definition['min']},{$definition['max']}"],
        ];
    }
}
