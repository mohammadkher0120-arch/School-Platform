<?php

declare(strict_types=1);

namespace App\Http\Requests\Exams;

final class UpdateExamRequest extends StoreExamRequest
{
    public function rules(): array
    {
        return array_map(static fn (array $rules): array => ['sometimes', ...$rules], parent::rules());
    }
}
