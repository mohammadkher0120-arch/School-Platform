<?php

declare(strict_types=1);

namespace App\Http\Requests\Chat;

use App\Http\Requests\StrictJsonRequest;
use Illuminate\Validation\Rule;

final class OpenDirectConversationRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return ['user_id' => ['bail', 'required', 'integer', 'min:1', Rule::exists('users', 'id')]];
    }
}
