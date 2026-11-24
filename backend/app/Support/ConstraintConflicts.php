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
        'students_student_number_unique' => 'A student with that number already exists.',
        'students_national_id_unique' => 'A student with that identification already exists.',
        'ex_tca_single_active_lead' => 'The section already has an active lead teacher for this subject in those dates.',
        'The assignment dates must fall within the academic year or term.' => 'The assignment dates must fall within the academic year or term.',
        'The assignment change would leave scheduled lessons uncovered.' => 'The change would leave scheduled lessons without a covering assignment.',
        'ex_timetable_room_slot' => 'The room is already booked for another lesson at that time.',
        'ex_holidays_no_overlap' => 'The holiday overlaps another holiday of this academic year.',
        'The holiday must fall within its academic year.' => 'The holiday must fall within its academic year.',
        'uq_rooms_code' => 'A room with that code already exists.',
        'uq_departments_code' => 'A department with that code already exists.',
        'uq_staff_positions_code' => 'A staff position with that code already exists.',
        'uq_staff_members_employee_number' => 'A staff member with that employee number already exists.',
        'uq_staff_members_national_id' => 'A staff member with that identification already exists.',
        'uq_staff_members_user_id' => 'That user account is already linked to a staff member.',
        'uq_daily_attendance_student_date' => 'Daily attendance is already recorded for one of these students on this date.',
        'uq_staff_attendance_teacher_date' => 'Attendance is already recorded for one of these people on this date.',
        'uq_staff_attendance_member_date' => 'Attendance is already recorded for one of these people on this date.',
        'chk_staff_attendance_times' => 'The check-out time must not be earlier than the check-in time.',
        'uq_grading_scales_code' => 'A grading scale with that code already exists.',
        'ex_grading_bands_no_overlap' => 'The grading bands overlap.',
        'uq_grading_band_label' => 'Two grading bands share the same label.',
        'uq_assessment_types_code' => 'An assessment type with that code already exists.',
        'uq_grading_scale_single_default' => 'Only one grading scale can be the default.',
        'uq_result_publication_active' => 'Results are already published for this scope. Revoke them before publishing again.',
        'Published results cannot be changed or removed.' => 'Published results cannot be changed or removed.',
        'uq_invoice_period_active' => 'The student already has an invoice for this period.',
        'uq_fee_structure' => 'That fee already exists for this grade and academic year.',
        'uq_fee_categories_code' => 'A fee category with that code already exists.',
        'uq_discounts_code' => 'A discount with that code already exists.',
        'uq_fee_assignment' => 'The student already has that fee.',
        'uq_student_discount' => 'The student already has that discount.',
        'uq_allocation_pair' => 'This payment is already applied to that invoice.',
        'The payment cannot be applied to this invoice.' => 'The payment cannot be applied to this invoice.',
        'The allocation exceeds the unallocated amount of the payment.' => 'The allocation exceeds the unallocated amount of the payment.',
        'The allocation exceeds the amount due on the invoice.' => 'The allocation exceeds the amount due on the invoice.',
        'The refund exceeds the unallocated amount of the payment.' => 'The refund exceeds the unallocated amount of the payment.',
        'The refund exceeds the amount applied to the invoice.' => 'The refund exceeds the amount applied to the invoice.',
        'An invoice with payments applied cannot be voided.' => 'An invoice with payments applied cannot be voided. Refund the payments first.',
        'The invoice lines must add up to the invoice total.' => 'The invoice lines must add up to the invoice total.',
        'Financial records cannot be changed or removed.' => 'Financial records cannot be changed or removed.',
        'chk_guardian_student_relationship' => 'The relationship type is not supported.',
        'uq_teachers_user_id' => 'That user account is already linked to a teacher.',
        'teachers_user_id_unique' => 'That user account is already linked to a teacher.',
        'guardians_national_id_unique' => 'A guardian with that identification already exists.',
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
        if (! in_array($state, ['23505', '23503', '23514', '23P01', 'P0001', '23000'], true)) {
            return null;
        }
        // Only the first line names the violated constraint. DETAIL lines can contain row values and are never matched.
        $detail = explode("\n", (string) ($exception->errorInfo[2] ?? ''), 2)[0];
        foreach (self::MAP as $name => $message) {
            // Constraint names appear quoted in PostgreSQL diagnostics. Trigger messages are matched as text.
            if (str_contains($detail, '"'.$name.'"') || (str_contains($name, ' ') && str_contains($detail, $name))) {
                return $message;
            }
        }

        return null;
    }
}
