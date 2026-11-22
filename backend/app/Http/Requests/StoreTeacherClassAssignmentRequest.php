<?php

namespace App\Http\Requests;

use App\Models\TeacherClassAssignment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use stdClass;

class StoreTeacherClassAssignmentRequest extends FormRequest
{
    protected const DATE_FORMAT = 'regex:/\A(?!0000)[0-9]{4}-[0-9]{2}-[0-9]{2}\z/';

    public function rules(): array
    {
        return [
            'teacher_id' => ['bail', 'required', 'integer:strict', 'min:1'],
            'subject_id' => ['bail', 'required', 'integer:strict', 'min:1'],
            'academic_term_id' => ['bail', 'nullable', 'integer:strict', 'min:1'],
            'role_in_class' => ['sometimes', 'bail', 'required', 'string', Rule::in(TeacherClassAssignment::ROLES)],
            'start_date' => ['bail', 'required', 'string', self::DATE_FORMAT, 'date_format:Y-m-d'],
            'end_date' => ['bail', 'nullable', 'string', self::DATE_FORMAT, 'date_format:Y-m-d'],
        ];
    }

    public function validationData(): array
    {
        $mediaType = strtolower(trim(explode(';', (string) $this->header('Content-Type'), 2)[0]));
        abort_unless($mediaType === 'application/json', 415);

        $body = json_decode($this->getContent());
        $data = $body instanceof stdClass ? get_object_vars($body) : [];
        if ((string) $this->server->get('QUERY_STRING', '') !== '' || $data === [] || array_diff_key($data, $this->rules()) !== []) {
            throw ValidationException::withMessages(['payload' => 'Supply a JSON object containing only allowed teacher assignment fields.']);
        }
        foreach (['academic_term_id', 'end_date'] as $field) {
            if (is_string($data[$field] ?? null) && trim($data[$field]) === '') {
                throw ValidationException::withMessages([$field => 'Supply a valid value or null.']);
            }
        }

        return $data;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            // Validated keys and restricted string values contain no literal quotes.
            $data = $validator->getData();
            $quotes = 2 * (count($data) + count(array_filter($data, is_string(...))));
            if (substr_count($this->getContent(), '"') !== $quotes) {
                $validator->errors()->add('payload', 'Supply each teacher assignment field exactly once.');
            }
        }];
    }
}
