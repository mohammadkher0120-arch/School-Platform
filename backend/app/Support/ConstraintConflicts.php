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
        'uq_homework_submissions_assignment_student' => ['concurrent_update', 'The submission was saved by another request. Reload it and try again.'],
        'uq_group_sessions_group_date' => ['session_exists', 'The group already has a session on that date.'],
        'uq_attendance_records_session_student' => ['concurrent_update', 'Attendance for this student was saved by another request. Reload and try again.'],
        'uq_exam_marks_exam_student' => ['concurrent_update', 'A mark for this student was saved by another request. Reload and try again.'],
        'Attendance corrections are append-only.' => ['correction_immutable', 'Attendance corrections cannot be changed or removed.'],
        'Mark corrections are append-only.' => ['correction_immutable', 'Mark corrections cannot be changed or removed.'],
        'uq_invoices_enrollment_open' => ['enrollment_already_invoiced', 'The enrollment already has an invoice. Void it before billing again.'],
        'The enrollment belongs to another student.' => ['invoice_enrollment_mismatch', 'The enrollment belongs to another student.'],
        'The payment cannot be applied to this invoice.' => ['allocation_target_invalid', 'The payment can only be applied to an open invoice of the same student.'],
        'The allocation exceeds the unallocated amount of the payment.' => ['payment_over_allocation', 'The allocations exceed the unallocated amount of the payment.'],
        'The allocation exceeds the amount due on the invoice.' => ['invoice_over_allocation', 'The allocation exceeds the amount due on the invoice.'],
        'The refund exceeds the unallocated amount of the payment.' => ['refund_exceeds_available', 'The refund exceeds the unallocated amount of the payment.'],
        'The refund exceeds the amount applied to the invoice.' => ['refund_exceeds_available', 'The refund exceeds the amount applied to the invoice.'],
        'An invoice with payments applied cannot be voided.' => ['invoice_not_voidable', 'An invoice with payments applied cannot be voided. Refund the payments first.'],
        'The invoice lines must add up to the invoice total.' => ['invoice_lines_mismatch', 'The invoice lines must add up to the invoice total.'],
        'Financial records cannot be changed or removed.' => ['finance_record_immutable', 'Financial records cannot be changed or removed.'],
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
