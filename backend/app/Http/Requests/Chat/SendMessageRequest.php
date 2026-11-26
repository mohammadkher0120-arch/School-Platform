<?php

declare(strict_types=1);

namespace App\Http\Requests\Chat;

use App\Http\Requests\StrictJsonRequest;

final class SendMessageRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return ['body' => ['bail', 'required', 'string', 'max:'.(int) config('institute.chat.max_message_length')]];
    }

    protected function trimmedFields(): array
    {
        return ['body'];
    }
}
