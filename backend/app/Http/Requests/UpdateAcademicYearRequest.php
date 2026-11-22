<?php

namespace App\Http\Requests;

class UpdateAcademicYearRequest extends StoreAcademicYearRequest
{
    public function rules(): array
    {
        return array_map(fn (array $rules): array => ['sometimes', ...$rules], parent::rules());
    }
}
