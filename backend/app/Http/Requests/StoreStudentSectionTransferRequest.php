<?php

namespace App\Http\Requests;

use App\Models\StudentEnrollment;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use stdClass;

class StoreStudentSectionTransferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'to_class_section_id' => ['bail', 'required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (! StudentEnrollment::isValidIdentifier($value)) {
                    $fail('The :attribute must be a positive decimal string within the bigint range.');
                }
            }],
            'transfer_date' => ['bail', 'required', 'string', 'regex:/\A(?!0000)[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', 'date_format:Y-m-d'],
        ];
    }

    public function validationData(): array
    {
        $mediaType = strtolower(trim(explode(';', (string) $this->header('Content-Type'), 2)[0]));
        abort_unless($mediaType === 'application/json', 415);

        $body = json_decode($this->getContent());
        $data = $body instanceof stdClass ? get_object_vars($body) : [];
        if ((string) $this->server->get('QUERY_STRING', '') !== '' || $data === [] || array_diff_key($data, $this->rules()) !== []) {
            throw ValidationException::withMessages(['payload' => 'Supply an object containing only transfer fields.']);
        }

        return $data;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            // Two validated keys and two restricted string values contain exactly eight quotes.
            if ($validator->errors()->isEmpty() && substr_count($this->getContent(), '"') !== 8) {
                $validator->errors()->add('payload', 'Supply each transfer field exactly once.');
            }
        }];
    }
}
