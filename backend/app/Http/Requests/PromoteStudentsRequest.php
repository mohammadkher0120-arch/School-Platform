<?php

namespace App\Http\Requests;

use App\Services\YearEndPromotion;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PromoteStudentsRequest extends StrictJsonRequest
{
    private const ID = ['bail', 'string', 'regex:/\A[1-9][0-9]{0,17}\z/'];

    public function rules(): array
    {
        return [
            'target_year_id' => ['required', ...self::ID],
            'decisions' => ['bail', 'required', 'array', 'list', 'min:1', 'max:500'],
            'decisions.*' => ['bail', 'array:enrollment_id,outcome,class_section_id'],
            'decisions.*.enrollment_id' => ['required', ...self::ID, 'distinct'],
            'decisions.*.outcome' => ['bail', 'required', 'string', Rule::in(YearEndPromotion::OUTCOMES)],
            'decisions.*.class_section_id' => ['nullable', ...self::ID],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            foreach ($this->validated('decisions') as $index => $decision) {
                $graduated = $decision['outcome'] === 'graduated';
                $section = $decision['class_section_id'] ?? null;
                if ($graduated && $section !== null) {
                    $validator->errors()->add("decisions.$index.class_section_id", 'A graduating student has no target class section.');
                }
                if (! $graduated && $section === null) {
                    $validator->errors()->add("decisions.$index.class_section_id", 'Choose the target class section.');
                }
            }
        }];
    }
}
