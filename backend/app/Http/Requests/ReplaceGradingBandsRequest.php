<?php

namespace App\Http\Requests;

class ReplaceGradingBandsRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'bands' => ['bail', 'required', 'array', 'list', 'min:1', 'max:30'],
            ...BandRules::rules('bands.*'),
        ];
    }
}
