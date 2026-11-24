<?php

namespace App\Http\Requests;

use Brick\Math\BigDecimal;
use Illuminate\Validation\Validator;

class ReplaceAssessmentWeightsRequest extends StrictJsonRequest
{
    protected function allowsEmptyPayload(): bool
    {
        return false;
    }

    public function rules(): array
    {
        return [
            'weights' => ['bail', 'present', 'array', 'list', 'max:20'],
            'weights.*' => ['bail', 'array:assessment_type_id,weight'],
            'weights.*.assessment_type_id' => ['bail', 'required', 'integer:strict', 'min:1', 'distinct:strict'],
            'weights.*.weight' => ['bail', 'required', 'string', 'regex:/\\A(?:100(?:\\.0{1,2})?|[1-9][0-9]?(?:\\.[0-9]{1,2})?|0\\.(?:0[1-9]|[1-9][0-9]?))\\z/'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $weights = $validator->getData()['weights'] ?? [];
            if ($validator->errors()->isNotEmpty() || $weights === []) {
                return;
            }
            $total = BigDecimal::sum(...array_column($weights, 'weight'));
            if (! $total->isEqualTo(100)) {
                $validator->errors()->add('weights', 'The weights must total exactly 100.');
            }
        }];
    }
}
