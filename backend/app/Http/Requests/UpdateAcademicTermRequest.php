<?php

namespace App\Http\Requests;

class UpdateAcademicTermRequest extends StoreAcademicTermRequest
{
    public function rules(): array
    {
        return array_map(fn (array $rules): array => ['sometimes', ...$rules], parent::rules());
    }
}
