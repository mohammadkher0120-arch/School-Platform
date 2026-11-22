<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use stdClass;

class UpdateSchoolProfileRequest extends FormRequest
{
    public function rules(): array
    {
        $text = ['bail', 'nullable', 'string', 'not_regex:/\x00/'];

        return [
            'name' => ['bail', 'sometimes', 'required', 'string', 'max:200', 'not_regex:/\x00/'],
            'legal_name' => [...$text, 'max:255'],
            'email' => [...$text, 'max:255', 'email:rfc'],
            'phone' => [...$text, 'max:50'],
            'website' => [...$text, 'max:255', 'url:http,https'],
            'address' => [...$text, 'max:2000'],
            'city' => [...$text, 'max:100'],
            'state_province' => [...$text, 'max:100'],
            'country_code' => ['bail', 'nullable', 'string', 'regex:/\A[A-Z]{2}\z/'],
            'postal_code' => [...$text, 'max:20'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->isJson() && ! (json_decode($this->getContent()) instanceof stdClass)) {
                    $validator->errors()->add('payload', 'The profile request must be a JSON object.');
                }

                // A form CSRF token is transport metadata. Profile values must come from the body.
                if ($this->query->count() !== 0
                    || array_diff_key($validator->getData(), $validator->getRules(), ['_token' => true]) !== []) {
                    $validator->errors()->add('payload', 'The request contains unsupported profile fields or query parameters.');
                }
            },
        ];
    }
}
