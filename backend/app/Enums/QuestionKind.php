<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * single: one correct option; multiple: one or more correct options, all of which must be chosen (and nothing else);
 * text: a written answer the teacher grades.
 */
enum QuestionKind: string
{
    case Single = 'single';
    case Multiple = 'multiple';
    case Text = 'text';

    public function isAutomatic(): bool
    {
        return $this !== self::Text;
    }
}
