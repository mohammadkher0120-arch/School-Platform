<?php

namespace App\Http\Requests;

class UpdateSchoolHolidayRequest extends StoreSchoolHolidayRequest
{
    public function rules(): array
    {
        return array_map(static fn (array $rule): array => ['sometimes', ...array_values(array_diff($rule, ['required']))], parent::rules());
    }
}
