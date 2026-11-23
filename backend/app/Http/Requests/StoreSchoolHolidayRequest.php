<?php

namespace App\Http\Requests;

use App\Models\SchoolHoliday;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreSchoolHolidayRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        $date = ['bail', 'required', 'string', 'regex:/\A(?!0000)[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', 'date_format:Y-m-d'];

        return [
            'name_ar' => ['bail', 'required', 'string', 'max:150'],
            'name_en' => ['bail', 'nullable', 'string', 'max:150'],
            'holiday_type' => ['bail', 'string', Rule::in(SchoolHoliday::TYPES)],
            'start_date' => $date,
            'end_date' => $date,
        ];
    }

    protected function trimmedFields(): array
    {
        return ['name_ar', 'name_en'];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $data = $validator->getData();
            if ($validator->errors()->isEmpty() && isset($data['start_date'], $data['end_date']) && $data['end_date'] < $data['start_date']) {
                $validator->errors()->add('end_date', 'The end date must be on or after the start date.');
            }
        }];
    }
}
