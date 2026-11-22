<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use stdClass;

class StudentMarkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('web')?->roles()->where('roles.name', 'school_admin')
            ->where('roles.is_system', true)->useWritePdo()->exists() === true;
    }

    public function rules(): array
    {
        $status = ['required', 'string', Rule::in(['graded', 'absent'])];
        // Accept decimal strings so JSON decoding preserves the exact score.
        $score = ['bail', 'present', 'nullable', 'string', 'regex:/\A[0-9]{1,8}(?:\.[0-9]{1,4})?\z/'];

        return $this->isMethod('PATCH') ? [
            'status' => $status,
            'score' => $score,
            'reason' => ['required', 'string', 'min:5', 'max:500', 'regex:/[\p{L}\p{N}]/u'],
        ] : [
            'records' => ['required', 'array', 'list', 'min:1', 'max:500'],
            'records.*' => ['required', 'array:student_id,status,score'],
            'records.*.student_id' => ['required', 'integer:strict', 'min:1', 'distinct:strict'],
            'records.*.status' => $status,
            'records.*.score' => $score,
        ];
    }

    public function validationData(): array
    {
        $mediaType = strtolower(trim(explode(';', (string) $this->header('Content-Type'), 2)[0]));
        abort_unless($mediaType === 'application/json', 415);
        $content = $this->getContent();
        $body = json_decode($content);
        $data = $body instanceof stdClass ? get_object_vars($body) : [];
        if ($data === [] || (string) $this->server->get('QUERY_STRING', '') !== '' || array_diff_key($data, $this->rules()) !== []) {
            throw ValidationException::withMessages(['payload' => 'Supply a JSON object containing only allowed mark fields.']);
        }
        if ($this->isMethod('POST') && is_array($data['records'] ?? null)) {
            $data['records'] = array_map(static fn (mixed $row): mixed => $row instanceof stdClass ? get_object_vars($row) : null, $data['records']);
        }
        if (is_string($data['reason'] ?? null)) {
            if (str_contains($data['reason'], "\0")) {
                throw ValidationException::withMessages(['reason' => 'Null characters are not allowed.']);
            }
            $data['reason'] = Str::trim($data['reason']);
        }

        return $data;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $data = $validator->getData();
            $patch = $this->isMethod('PATCH');
            $rows = $patch ? [$data] : $data['records'];
            foreach ($rows as $index => $row) {
                $score = $row['score'];
                if ($row['status'] === 'absent' ? $score !== null : $score === null || trim($score) === '') {
                    $validator->errors()->add($patch ? 'score' : "records.$index.score", 'An absent mark requires a null score and a graded mark requires a decimal score.');
                }
            }
            // After field validation only the known keys can contribute colons outside strings.
            $strings = <<<'REGEX'
                ~"(?:[^"\\]++|\\.)*"~s
                REGEX;
            $members = preg_replace($strings, '""', $this->getContent());
            $expected = $patch ? count($data) : 1 + 3 * count($rows);
            if ($members === null || substr_count($members, ':') !== $expected) {
                $validator->errors()->add('payload', 'Supply each mark field exactly once.');
            }
        }];
    }
}
