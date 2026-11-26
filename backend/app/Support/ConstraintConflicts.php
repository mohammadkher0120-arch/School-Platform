<?php

declare(strict_types=1);

namespace App\Support;

use PDOException;
use Throwable;

/**
 * The single registry that turns a violated PostgreSQL constraint into a client-facing conflict. Constraint, index and
 * trigger names are the identifiers declared in the migrations. Services check the same rules first and throw domain
 * exceptions; this registry answers when two requests race past those checks and the database has the last word.
 */
final class ConstraintConflicts
{
    /** @var array<string, array{0: string, 1: string}> name => [error_code, message] */
    public const MAP = [
        'uq_users_email_lower' => ['email_taken', 'A user with that email already exists.'],
        'uq_teachers_user' => ['account_link_invalid', 'That user account is already linked to a teacher.'],
        'uq_students_user' => ['account_link_invalid', 'That user account is already linked to a student.'],
        'uq_students_number' => ['student_number_taken', 'A student with that number already exists.'],
        'uq_courses_code' => ['course_code_taken', 'A course with that code already exists.'],
        'uq_enrollments_active_student_group' => ['already_enrolled', 'The student is already actively enrolled in this group.'],
    ];

    /** SQLSTATE values meaning another transaction holds a conflicting lock or the statement was rolled back. */
    public const CONTENTION_STATES = ['55P03', '40001', '40P01'];

    /** SQLSTATE values for a row that is still referenced: foreign_key_violation and restrict_violation. */
    public const REFERENCE_STATES = ['23503', '23001'];

    /** SQLSTATE values for integrity violations whose constraint may be registered above. */
    private const INTEGRITY_STATES = ['23505', '23503', '23001', '23514', '23P01', 'P0001', '23000'];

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
     * The registered [error_code, message] for the violated constraint, or null when the error is not a known conflict.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function match(PDOException $exception): ?array
    {
        if (! in_array(self::state($exception), self::INTEGRITY_STATES, true)) {
            return null;
        }
        // Only the first line names the violated constraint. DETAIL lines can contain row values and are never matched.
        $detail = explode("\n", (string) ($exception->errorInfo[2] ?? ''), 2)[0];
        foreach (self::MAP as $name => $conflict) {
            // Constraint names appear quoted in PostgreSQL diagnostics. Trigger messages are matched as text.
            if (str_contains($detail, '"'.$name.'"') || (str_contains($name, ' ') && str_contains($detail, $name))) {
                return $conflict;
            }
        }

        return null;
    }
}
