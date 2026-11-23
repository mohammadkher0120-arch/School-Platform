<?php

namespace App\Support;

use PDOException;
use Throwable;

/**
 * The single registry that turns a violated PostgreSQL constraint into a client-facing conflict message.
 * Constraint, index and trigger names are the identifiers declared in the migrations.
 */
final class ConstraintConflicts
{
    public const MAP = [
        'students_national_id_unique' => 'A student with that identification already exists.',
        'chk_guardian_student_relationship' => 'The relationship type is not supported.',
        'uq_teachers_user_id' => 'That user account is already linked to a teacher.',
        'teachers_user_id_unique' => 'That user account is already linked to a teacher.',
        'guardians_user_id_unique' => 'That user account is already linked to a guardian.',
    ];

    /** SQLSTATE values meaning another transaction holds a conflicting lock or the statement was rolled back. */
    public const CONTENTION_STATES = ['55P03', '40001', '40P01'];

    public static function pdo(Throwable $exception): ?PDOException
    {
        while ($exception !== null) {
            if ($exception instanceof PDOException) {
                return $exception;
            }
            $exception = $exception->getPrevious();
        }

        return null;
    }

    public static function state(PDOException $exception): string
    {
        return (string) ($exception->errorInfo[0] ?? $exception->getCode());
    }

    /**
     * The registered message for the violated constraint, or null when the error is not a known conflict.
     */
    public static function message(PDOException $exception): ?string
    {
        $state = self::state($exception);
        if (! in_array($state, ['23505', '23503', '23514', '23P01', 'P0001'], true)) {
            return null;
        }
        $detail = (string) ($exception->errorInfo[2] ?? '');
        foreach (self::MAP as $name => $message) {
            if (str_contains($detail, '"'.$name.'"') || str_contains($detail, '['.$name.']')) {
                return $message;
            }
        }

        return null;
    }
}
