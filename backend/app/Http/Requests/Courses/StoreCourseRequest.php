<?php

declare(strict_types=1);

namespace App\Http\Requests\Courses;

use App\Http\Requests\Money;
use App\Http\Requests\StrictJsonRequest;

class StoreCourseRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'code' => ['bail', 'required', 'string', 'max:30', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/'],
            'name' => ['bail', 'required', 'string', 'max:200'],
            'description' => ['bail', 'nullable', 'string', 'max:5000'],
            'default_price' => Money::rule(positive: false),
            'duration_hours' => ['bail', 'nullable', 'integer', 'min:1', 'max:10000'],
            'is_active' => ['bail', 'sometimes', 'boolean'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['code', 'name', 'description'];
    }
}
