<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use stdClass;

class StudentAttendanceRequest extends FormRequest
{
    private const STATUSES = ['present', 'absent', 'late', 'excused'];

    public function rules(): array
    {
        $status = ['required', 'string', Rule::in(self::STATUSES)];

        return $this->isMethod('PATCH') ? ['status' => $status] : [
            'records' => ['required', 'array', 'list', 'min:1', 'max:500'],
            'records.*' => ['required', 'array:student_id,status'],
            'records.*.student_id' => ['required', 'integer:strict', 'min:1', 'distinct:strict'],
            'records.*.status' => $status,
        ];
    }

    public function validationData(): array
    {
        $mediaType = strtolower(trim(explode(';', (string) $this->header('Content-Type'), 2)[0]));
        abort_unless($mediaType === 'application/json', 415);

        $body = json_decode($this->getContent());
        $data = $body instanceof stdClass ? get_object_vars($body) : [];
        if ($this->isMethod('POST') && is_array($data['records'] ?? null)) {
            $data['records'] = array_map(static fn (mixed $row): mixed => $row instanceof stdClass ? get_object_vars($row) : null, $data['records']);
        }
        if ($data === [] || (string) $this->server->get('QUERY_STRING', '') !== '' || array_diff_key($data, $this->rules()) !== []) {
            throw ValidationException::withMessages(['payload' => 'Supply a JSON object containing only allowed attendance fields.']);
        }

        return $data;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty()) {
                // Valid field names and statuses have no embedded quotes.
                $quotes = $this->isMethod('PATCH') ? 4 : 2 + 6 * count($validator->getData()['records']);
                if (substr_count($this->getContent(), '"') !== $quotes) {
                    $validator->errors()->add('payload', 'Supply each field exactly once.');
                }
            }
        }];
    }
}
