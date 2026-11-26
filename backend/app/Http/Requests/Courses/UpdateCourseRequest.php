<?php

declare(strict_types=1);

namespace App\Http\Requests\Courses;

final class UpdateCourseRequest extends StoreCourseRequest
{
    public function rules(): array
    {
        return array_map(static fn (array $rules): array => ['sometimes', ...$rules], parent::rules());
    }
}
