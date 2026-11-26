<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * A direct conversation outside the allowed pairs, such as student to student.
 */
final class DirectConversationForbiddenException extends ApiException
{
    public const MESSAGE = 'Direct messages are only possible between a teacher and a student of their group, or with the administration.';

    public function errorCode(): string
    {
        return 'direct_chat_not_allowed';
    }

    public function status(): int
    {
        return 403;
    }
}
