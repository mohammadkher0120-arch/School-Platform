<?php

namespace App\Http\Requests;

class StoreGradingScaleRequest extends StrictJsonRequest
{
    public const PERCENT = '/\\A(?:100(?:\\.0{1,2})?|[0-9]{1,2}(?:\\.[0-9]{1,2})?)\\z/';

    public function rules(): array
    {
        return [
            'code' => ['bail', 'required', 'string', 'max:50'],
            'name_ar' => ['bail', 'required', 'string', 'max:100'],
            'name_en' => ['bail', 'nullable', 'string', 'max:100'],
            'pass_percentage' => ['bail', 'string', 'regex:'.self::PERCENT],
            'is_default' => ['bail', 'boolean:strict'],
            'bands' => ['bail', 'array', 'list', 'max:30'],
            ...BandRules::rules('bands.*'),
        ];
    }

    protected function trimmedFields(): array
    {
        return ['code', 'name_ar', 'name_en'];
    }
}
