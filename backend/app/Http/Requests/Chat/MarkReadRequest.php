<?php

declare(strict_types=1);

namespace App\Http\Requests\Chat;

use App\Http\Requests\StrictJsonRequest;
use App\Models\Conversation;
use Illuminate\Validation\Rule;

final class MarkReadRequest extends StrictJsonRequest
{
    protected function allowsEmptyPayload(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var Conversation $conversation */
        $conversation = $this->route('conversation');

        return ['message_id' => ['bail', 'sometimes', 'nullable', 'integer', 'min:1', Rule::exists('messages', 'id')->where('conversation_id', $conversation->id)]];
    }
}
