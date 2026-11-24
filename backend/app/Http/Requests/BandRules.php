<?php

namespace App\Http\Requests;

/**
 * The validation rules of one grading band, shared by scale creation and band replacement.
 */
final class BandRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(string $prefix): array
    {
        return [
            $prefix => ['bail', 'array:label,name_ar,name_en,min_percentage,max_percentage,grade_point'],
            $prefix.'.label' => ['bail', 'required', 'string', 'min:1', 'max:30'],
            $prefix.'.name_ar' => ['bail', 'nullable', 'string', 'max:100'],
            $prefix.'.name_en' => ['bail', 'nullable', 'string', 'max:100'],
            $prefix.'.min_percentage' => ['bail', 'required', 'string', 'regex:'.StoreGradingScaleRequest::PERCENT],
            $prefix.'.max_percentage' => ['bail', 'required', 'string', 'regex:'.StoreGradingScaleRequest::PERCENT],
            $prefix.'.grade_point' => ['bail', 'nullable', 'string', 'regex:/\\A[0-9]{1,2}(?:\\.[0-9]{1,2})?\\z/'],
        ];
    }
}
