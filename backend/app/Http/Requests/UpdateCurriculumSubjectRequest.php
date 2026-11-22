<?php

namespace App\Http\Requests;

class UpdateCurriculumSubjectRequest extends StoreCurriculumSubjectRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['subject_id']);

        return $rules;
    }
}
