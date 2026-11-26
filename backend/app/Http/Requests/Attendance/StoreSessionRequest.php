<?php

declare(strict_types=1);

namespace App\Http\Requests\Attendance;

use App\Http\Requests\StrictJsonRequest;

final class StoreSessionRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'session_date' => ['bail', 'required', 'date_format:Y-m-d'],
            'topic' => ['bail', 'nullable', 'string', 'max:200'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['topic'];
    }
}
