<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Console\ManuallyFailedException;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\DatabaseSafetyGuard;
use Throwable;

class SchoolTestMigrateIncrementalCommand extends Command
{
    protected $signature = 'school:test-migrate-incremental {bundle : Approved incremental migration bundle}';

    protected $description = 'Apply an approved migration bundle to the isolated PostgreSQL test database';

    private const CORE_TABLES = [
        'academic_terms', 'academic_years', 'cache', 'cache_locks', 'class_sections', 'curriculum_subjects',
        'educational_stages', 'failed_jobs', 'grade_levels', 'guardian_student', 'guardians', 'job_batches', 'jobs',
        'migrations', 'password_reset_tokens', 'permission_role', 'permissions', 'role_user', 'roles',
        'school_profile', 'school_settings', 'sessions', 'student_enrollments', 'student_section_transfers',
        'students', 'subjects', 'teacher_class_assignments', 'teachers', 'users',
    ];

    private const BUNDLES = [
        'timetables-v1' => [
            'files' => [
                '2026_11_13_000001_create_school_periods_table.php',
                '2026_11_13_000002_create_weekly_timetable_entries_table.php',
            ],
            'tables' => ['school_periods', 'weekly_timetable_entries'],
            'extensions' => [],
            'alter' => ['academic_terms', 'teacher_class_assignments'],
            'prerequisites' => ['academic_terms.uq_academic_terms_id_year' => 'u'],
            'constraints' => [
                'academic_terms.uq_timetable_term_dates' => 'u',
                'school_periods.chk_school_period_times' => 'c',
                'school_periods.ex_school_period_times' => 'x',
                'school_periods.fk_school_period_term' => 'f',
                'school_periods.uq_school_period_number' => 'u',
                'school_periods.uq_school_period_scope_times' => 'u',
                'teacher_class_assignments.uq_timetable_teacher_assignment' => 'u',
                'weekly_timetable_entries.chk_timetable_weekday_occurs' => 'c',
                'weekly_timetable_entries.ex_timetable_section_slot' => 'x',
                'weekly_timetable_entries.ex_timetable_teacher_slot' => 'x',
                'weekly_timetable_entries.fk_timetable_assignment' => 'f',
                'weekly_timetable_entries.fk_timetable_period' => 'f',
                'weekly_timetable_entries.fk_timetable_term' => 'f',
            ],
            'indexes' => ['idx_timetable_assignment', 'idx_timetable_period', 'idx_timetable_section_week'],
            'trigger' => ['weekly_timetable_entries', 'trg_weekly_timetable_assignment'],
            'function' => 'check_weekly_timetable_assignment',
        ],
        'attendance-v1' => [
            'files' => ['2026_11_13_000003_create_student_attendance_tables.php'],
            'tables' => ['attendance_sessions', 'student_attendance_records', 'student_attendance_corrections'],
            'extensions' => [],
            'alter' => ['student_section_transfers'],
            'prerequisites' => [
                'academic_terms.uq_academic_terms_id_year' => 'u',
                'class_sections.uq_class_sections_id_year' => 'u',
                'student_enrollments.uq_student_enrollments_ref' => 'u',
            ],
            'constraints' => [
                'attendance_sessions.fk_attendance_session_term' => 'f',
                'attendance_sessions.fk_attendance_session_section' => 'f',
                'attendance_sessions.uq_attendance_session_lesson_date' => 'u',
                'attendance_sessions.uq_attendance_session_section_slot' => 'u',
                'attendance_sessions.uq_attendance_session_scope' => 'u',
                'student_attendance_records.chk_student_attendance_status' => 'c',
                'student_attendance_records.fk_student_attendance_session' => 'f',
                'student_attendance_records.fk_student_attendance_enrollment' => 'f',
                'student_attendance_records.uq_student_attendance_session_student' => 'u',
                'student_attendance_corrections.fk_attendance_correction_record' => 'f',
                'student_attendance_corrections.chk_attendance_correction_status' => 'c',
            ],
            'indexes' => ['idx_attendance_record_enrollment', 'idx_attendance_correction_record'],
            'trigger' => ['student_section_transfers', 'trg_protect_attendance_on_transfer'],
            'function' => 'protect_attendance_on_transfer',
        ],
        'assessments-v1' => [
            'files' => ['2026_11_13_000004_create_assessments_table.php'],
            'tables' => ['assessments'],
            'extensions' => [],
            'alter' => ['curriculum_subjects'],
            'references' => ['academic_terms', 'class_sections'],
            'prerequisites' => [
                'academic_terms.uq_timetable_term_dates' => 'u',
                'class_sections.uq_class_sections_id_year_grade' => 'u',
                'curriculum_subjects.uq_curriculum_subjects_year_grade_subject' => 'u',
            ],
            'constraints' => [
                'curriculum_subjects.uq_curriculum_subjects_assessment_scope' => 'u',
                'assessments.assessments_pkey' => 'p',
                'assessments.fk_assessments_term' => 'f',
                'assessments.fk_assessments_section' => 'f',
                'assessments.fk_assessments_curriculum' => 'f',
                'assessments.chk_assessments_mandatory_subject' => 'c',
                'assessments.chk_assessments_term_date' => 'c',
                'assessments.chk_assessments_title' => 'c',
                'assessments.chk_assessments_maximum_score' => 'c',
            ],
            'indexes' => ['idx_assessments_term_section_date', 'idx_assessments_curriculum'],
        ],
        'marks-v1' => [
            'files' => ['2026_11_13_000005_create_student_marks_tables.php'],
            'tables' => ['student_marks', 'student_mark_corrections'],
            'extensions' => [],
            'alter' => ['assessments', 'student_section_transfers'],
            'references' => ['student_enrollments', 'users'],
            'prerequisites' => [
                'assessments.assessments_pkey' => 'p',
                'student_enrollments.uq_student_enrollments_ref' => 'u',
            ],
            'constraints' => [
                'assessments.uq_assessments_mark_scope' => 'u',
                'student_marks.student_marks_pkey' => 'p',
                'student_marks.fk_student_marks_assessment' => 'f',
                'student_marks.fk_student_marks_enrollment' => 'f',
                'student_marks.fk_student_marks_recorder' => 'f',
                'student_marks.uq_student_marks_assessment_student' => 'u',
                'student_marks.chk_student_marks_score' => 'c',
                'student_mark_corrections.student_mark_corrections_pkey' => 'p',
                'student_mark_corrections.fk_student_mark_corrections_mark' => 'f',
                'student_mark_corrections.fk_student_mark_corrections_actor' => 'f',
                'student_mark_corrections.chk_student_mark_corrections_previous' => 'c',
                'student_mark_corrections.chk_student_mark_corrections_new' => 'c',
                'student_mark_corrections.chk_student_mark_corrections_reason' => 'c',
                'student_mark_corrections.chk_student_mark_corrections_change' => 'c',
            ],
            'indexes' => ['idx_student_marks_enrollment_date', 'idx_student_mark_corrections_mark'],
            'triggers' => [
                ['student_section_transfers', 'trg_protect_marks_on_transfer', 'protect_marks_on_transfer'],
                ['student_mark_corrections', 'trg_protect_student_mark_corrections', 'prevent_student_mark_history_mutation'],
                ['student_marks', 'trg_preserve_student_marks', 'prevent_student_mark_history_mutation'],
            ],
        ],
        'users-email-v1' => [
            'files' => ['2026_11_23_000001_enforce_case_insensitive_user_email.php'],
            'tables' => [],
            'extensions' => [],
            'alter' => ['users'],
            'prerequisites' => [],
            'constraints' => [],
            'indexes' => ['uq_users_email_lower'],
        ],
        'users-active-v1' => [
            'files' => ['2026_11_23_000002_add_users_is_active.php'],
            'tables' => [],
            'extensions' => [],
            'alter' => ['users'],
            'prerequisites' => [],
            'constraints' => [],
            'indexes' => ['idx_users_is_active'],
        ],
        'calendar-overlap-v1' => [
            'files' => ['2026_11_23_000003_prevent_overlapping_academic_calendar.php'],
            'tables' => [],
            'extensions' => [],
            'alter' => ['academic_years', 'academic_terms'],
            'prerequisites' => [],
            'constraints' => [
                'academic_years.ex_academic_years_no_overlap' => 'x',
                'academic_terms.ex_academic_terms_no_overlap' => 'x',
            ],
            'indexes' => [],
        ],
        'attendance-integrity-v1' => [
            'files' => ['2026_11_23_000004_harden_attendance_integrity.php'],
            'tables' => [],
            'extensions' => [],
            'alter' => ['weekly_timetable_entries', 'attendance_sessions', 'student_attendance_corrections'],
            'prerequisites' => [],
            'constraints' => [
                'weekly_timetable_entries.uq_timetable_attendance_scope' => 'u',
                'attendance_sessions.fk_attendance_session_lesson' => 'f',
            ],
            'indexes' => [],
            'triggers' => [
                ['student_attendance_corrections', 'trg_protect_attendance_corrections', 'prevent_attendance_correction_mutation'],
            ],
        ],
        'fk-indexes-v1' => [
            'files' => ['2026_11_23_000005_add_missing_foreign_key_indexes.php'],
            'tables' => [],
            'extensions' => [],
            'alter' => [
                'student_enrollments', 'class_sections', 'curriculum_subjects', 'teacher_class_assignments',
                'attendance_sessions', 'student_attendance_records', 'student_attendance_corrections',
                'student_marks', 'student_mark_corrections', 'student_section_transfers',
            ],
            'prerequisites' => [],
            'constraints' => [],
            'indexes' => [
                'idx_se_year_id', 'idx_se_grade', 'idx_class_sections_grade', 'idx_curriculum_grade',
                'idx_curriculum_subject', 'idx_tca_curriculum', 'idx_tca_term', 'idx_attendance_session_assignment',
                'idx_attendance_session_period', 'idx_attendance_session_recorder', 'idx_attendance_record_recorder',
                'idx_attendance_correction_actor', 'idx_student_marks_recorder', 'idx_student_mark_corrections_actor',
                'idx_sst_transferred_by',
            ],
        ],
        'guardian-relationship-v1' => [
            'files' => ['2026_11_24_000001_constrain_guardian_relationship_types.php'],
            'tables' => [],
            'extensions' => [],
            'alter' => ['guardian_student'],
            'prerequisites' => [],
            'constraints' => ['guardian_student.chk_guardian_student_relationship' => 'c'],
            'indexes' => [],
        ],
        'admissions-v1' => [
            'files' => [
                '2026_11_24_000002_create_admission_tables.php',
            ],
            'tables' => [
                'admission_applications',
                'admission_documents',
            ],
            'extensions' => [],
            'alter' => [],
            'references' => [
                'academic_years',
                'grade_levels',
                'users',
                'students',
                'student_enrollments',
            ],
            'prerequisites' => [],
            'constraints' => [
                'admission_applications.uq_admission_application_number' => 'u',
                'admission_applications.uq_admission_student' => 'u',
                'admission_applications.uq_admission_enrollment' => 'u',
                'admission_applications.fk_admission_year' => 'f',
                'admission_applications.fk_admission_grade' => 'f',
                'admission_applications.fk_admission_decider' => 'f',
                'admission_applications.fk_admission_student' => 'f',
                'admission_applications.fk_admission_enrollment' => 'f',
                'admission_applications.fk_admission_creator' => 'f',
                'admission_applications.chk_admission_status' => 'c',
                'admission_applications.chk_admission_gender' => 'c',
                'admission_applications.chk_admission_relationship' => 'c',
                'admission_applications.chk_admission_enrolled_links' => 'c',
                'admission_documents.uq_admission_document_path' => 'u',
                'admission_documents.fk_admission_document_application' => 'f',
                'admission_documents.fk_admission_document_uploader' => 'f',
                'admission_documents.chk_admission_document_type' => 'c',
                'admission_documents.chk_admission_document_size' => 'c',
            ],
            'indexes' => [
                'idx_admission_status',
                'idx_admission_year_grade',
                'idx_admission_grade',
                'idx_admission_decider',
                'idx_admission_creator',
                'idx_admission_document_application',
                'idx_admission_document_uploader',
            ],
        ],
        'staff-v1' => [
            'files' => [
                '2026_11_24_000003_create_staff_tables.php',
            ],
            'tables' => [
                'departments',
                'staff_positions',
                'staff_members',
            ],
            'extensions' => [],
            'alter' => [],
            'references' => [
                'users',
            ],
            'prerequisites' => [],
            'constraints' => [
                'departments.uq_departments_code' => 'u',
                'staff_positions.uq_staff_positions_code' => 'u',
                'staff_positions.fk_staff_positions_department' => 'f',
                'staff_members.uq_staff_members_employee_number' => 'u',
                'staff_members.uq_staff_members_national_id' => 'u',
                'staff_members.uq_staff_members_user_id' => 'u',
                'staff_members.fk_staff_members_user' => 'f',
                'staff_members.fk_staff_members_department' => 'f',
                'staff_members.fk_staff_members_position' => 'f',
                'staff_members.chk_staff_members_gender' => 'c',
            ],
            'indexes' => [
                'idx_staff_positions_department',
                'idx_staff_members_department',
                'idx_staff_members_position',
            ],
        ],
        'rooms-v1' => [
            'files' => [
                '2026_11_24_000004_create_rooms_and_timetable_room_exclusion.php',
            ],
            'tables' => [
                'rooms',
            ],
            'extensions' => [],
            'alter' => [
                'class_sections',
                'weekly_timetable_entries',
            ],
            'prerequisites' => [],
            'constraints' => [
                'rooms.uq_rooms_code' => 'u',
                'rooms.chk_rooms_type' => 'c',
                'rooms.chk_rooms_capacity' => 'c',
                'class_sections.fk_class_sections_room' => 'f',
                'weekly_timetable_entries.fk_timetable_room' => 'f',
                'weekly_timetable_entries.ex_timetable_room_slot' => 'x',
            ],
            'indexes' => [
                'idx_class_sections_room',
                'idx_timetable_room',
            ],
        ],
        'holidays-v1' => [
            'files' => [
                '2026_11_24_000005_create_school_holidays_table.php',
            ],
            'tables' => [
                'school_holidays',
            ],
            'extensions' => [],
            'alter' => [],
            'references' => [
                'academic_years',
            ],
            'prerequisites' => [],
            'constraints' => [
                'school_holidays.fk_holiday_year' => 'f',
                'school_holidays.chk_holiday_type' => 'c',
                'school_holidays.chk_holiday_dates' => 'c',
                'school_holidays.ex_holidays_no_overlap' => 'x',
            ],
            'indexes' => [
                'idx_holiday_dates',
            ],
            'triggers' => [
                ['school_holidays', 'trg_holiday_within_year', 'check_holiday_within_year'],
            ],
        ],
        'assignment-integrity-v1' => [
            'files' => [
                '2026_11_24_000006_harden_teacher_class_assignments.php',
            ],
            'tables' => [],
            'extensions' => [],
            'alter' => [
                'teacher_class_assignments',
            ],
            'prerequisites' => [],
            'constraints' => [
                'teacher_class_assignments.ex_tca_single_active_lead' => 'x',
            ],
            'indexes' => [],
            'triggers' => [
                ['teacher_class_assignments', 'trg_tca_calendar_bounds', 'check_tca_calendar_bounds'],
                ['teacher_class_assignments', 'trg_tca_timetable_coverage', 'check_tca_timetable_coverage'],
            ],
        ],
        'attendance-extensions-v1' => [
            'files' => [
                '2026_11_25_000001_create_daily_and_staff_attendance_tables.php',
            ],
            'tables' => [
                'daily_attendance_records',
                'daily_attendance_corrections',
                'staff_attendance_records',
            ],
            'extensions' => [],
            'alter' => [],
            'references' => [
                'student_enrollments',
                'academic_terms',
                'users',
                'teachers',
                'staff_members',
            ],
            'prerequisites' => [],
            'constraints' => [
                'daily_attendance_records.chk_daily_attendance_status' => 'c',
                'daily_attendance_records.uq_daily_attendance_student_date' => 'u',
                'daily_attendance_records.fk_daily_attendance_enrollment' => 'f',
                'daily_attendance_records.fk_daily_attendance_term' => 'f',
                'daily_attendance_records.fk_daily_attendance_recorder' => 'f',
                'daily_attendance_corrections.chk_daily_correction_status' => 'c',
                'daily_attendance_corrections.fk_daily_correction_record' => 'f',
                'daily_attendance_corrections.fk_daily_correction_actor' => 'f',
                'staff_attendance_records.chk_staff_attendance_status' => 'c',
                'staff_attendance_records.chk_staff_attendance_subject' => 'c',
                'staff_attendance_records.chk_staff_attendance_times' => 'c',
                'staff_attendance_records.uq_staff_attendance_teacher_date' => 'u',
                'staff_attendance_records.uq_staff_attendance_member_date' => 'u',
                'staff_attendance_records.fk_staff_attendance_teacher' => 'f',
                'staff_attendance_records.fk_staff_attendance_member' => 'f',
                'staff_attendance_records.fk_staff_attendance_recorder' => 'f',
            ],
            'indexes' => [
                'idx_daily_attendance_section_date',
                'idx_daily_attendance_enrollment',
                'idx_daily_attendance_term',
                'idx_daily_attendance_recorder',
                'idx_daily_correction_record',
                'idx_daily_correction_actor',
                'idx_staff_attendance_date',
                'idx_staff_attendance_recorder',
            ],
            'triggers' => [
                ['daily_attendance_corrections', 'trg_protect_daily_attendance_corrections', 'prevent_daily_attendance_correction_mutation'],
            ],
        ],
        'grading-v1' => [
            'files' => [
                '2026_11_26_000001_create_grading_tables.php',
            ],
            'tables' => [
                'grading_scales',
                'grading_scale_bands',
                'assessment_types',
                'assessment_weights',
            ],
            'extensions' => [],
            'alter' => [
                'assessments',
            ],
            'references' => [
                'academic_terms',
                'curriculum_subjects',
            ],
            'prerequisites' => [],
            'constraints' => [
                'grading_scales.uq_grading_scales_code' => 'u',
                'grading_scales.chk_grading_scales_pass' => 'c',
                'grading_scale_bands.fk_grading_band_scale' => 'f',
                'grading_scale_bands.uq_grading_band_label' => 'u',
                'grading_scale_bands.chk_grading_band_range' => 'c',
                'grading_scale_bands.chk_grading_band_point' => 'c',
                'grading_scale_bands.ex_grading_bands_no_overlap' => 'x',
                'assessment_types.uq_assessment_types_code' => 'u',
                'assessment_weights.chk_assessment_weight_range' => 'c',
                'assessment_weights.uq_assessment_weight' => 'u',
                'assessment_weights.fk_weight_term' => 'f',
                'assessment_weights.fk_weight_curriculum' => 'f',
                'assessment_weights.fk_weight_type' => 'f',
                'assessments.fk_assessments_type' => 'f',
            ],
            'indexes' => [
                'uq_grading_scale_single_default',
                'idx_weight_type',
                'idx_weight_curriculum',
                'idx_assessments_type',
            ],
        ],
        'results-v1' => [
            'files' => [
                '2026_11_26_000002_create_result_publication_tables.php',
            ],
            'tables' => [
                'result_publications',
                'result_student_totals',
                'result_subject_scores',
            ],
            'extensions' => [],
            'alter' => [],
            'references' => [
                'academic_terms',
                'class_sections',
                'users',
                'students',
                'student_enrollments',
                'subjects',
            ],
            'prerequisites' => [],
            'constraints' => [
                'result_publications.chk_result_kind' => 'c',
                'result_publications.chk_result_term_kind' => 'c',
                'result_publications.chk_result_status' => 'c',
                'result_publications.chk_result_revocation' => 'c',
                'result_publications.chk_result_version' => 'c',
                'result_publications.chk_result_pass' => 'c',
                'result_publications.fk_result_term' => 'f',
                'result_publications.fk_result_section' => 'f',
                'result_publications.fk_result_scale' => 'f',
                'result_publications.fk_result_publisher' => 'f',
                'result_publications.fk_result_revoker' => 'f',
                'result_student_totals.chk_result_total_range' => 'c',
                'result_student_totals.chk_result_total_rank' => 'c',
                'result_student_totals.uq_result_total_student' => 'u',
                'result_student_totals.fk_result_total_publication' => 'f',
                'result_student_totals.fk_result_total_student' => 'f',
                'result_student_totals.fk_result_total_enrollment' => 'f',
                'result_subject_scores.chk_result_subject_range' => 'c',
                'result_subject_scores.uq_result_subject_student' => 'u',
                'result_subject_scores.fk_result_subject_publication' => 'f',
                'result_subject_scores.fk_result_subject_student' => 'f',
                'result_subject_scores.fk_result_subject_subject' => 'f',
            ],
            'indexes' => [
                'uq_result_publication_version',
                'uq_result_publication_active',
                'idx_result_section',
                'idx_result_term',
                'idx_result_scale',
                'idx_result_publisher',
                'idx_result_revoker',
                'idx_result_total_student',
                'idx_result_total_enrollment',
                'idx_result_subject_student',
                'idx_result_subject_subject',
            ],
            'triggers' => [
                ['result_student_totals', 'trg_protect_result_totals', 'prevent_published_result_mutation'],
                ['result_subject_scores', 'trg_protect_result_subjects', 'prevent_published_result_mutation'],
                ['result_publications', 'trg_protect_result_publication_removal', 'prevent_published_result_mutation'],
                ['result_publications', 'trg_guard_result_publication_update', 'guard_result_publication_update'],
            ],
        ],
        'finance-v1' => [
            'files' => [
                '2026_11_27_000001_create_finance_tables.php',
            ],
            'tables' => [
                'fee_categories',
                'fee_structures',
                'discounts',
                'student_fee_assignments',
                'student_discounts',
                'invoices',
                'invoice_lines',
                'payments',
                'payment_allocations',
                'refunds',
                'ledger_entries',
            ],
            'extensions' => [],
            'alter' => [],
            'references' => [
                'academic_years',
                'grade_levels',
                'students',
                'users',
            ],
            'prerequisites' => [],
            'constraints' => [
                'fee_categories.uq_fee_categories_code' => 'u',
                'fee_structures.chk_fee_structure_amount' => 'c',
                'fee_structures.uq_fee_structure' => 'u',
                'fee_structures.fk_fee_structure_year' => 'f',
                'fee_structures.fk_fee_structure_grade' => 'f',
                'fee_structures.fk_fee_structure_category' => 'f',
                'discounts.uq_discounts_code' => 'u',
                'discounts.chk_discount_kind' => 'c',
                'discounts.chk_discount_value' => 'c',
                'student_fee_assignments.chk_fee_assignment_amount' => 'c',
                'student_fee_assignments.uq_fee_assignment' => 'u',
                'student_fee_assignments.fk_fee_assignment_student' => 'f',
                'student_fee_assignments.fk_fee_assignment_structure' => 'f',
                'student_fee_assignments.fk_fee_assignment_user' => 'f',
                'student_discounts.fk_student_discount_student' => 'f',
                'student_discounts.fk_student_discount_year' => 'f',
                'student_discounts.fk_student_discount_discount' => 'f',
                'student_discounts.fk_student_discount_category' => 'f',
                'student_discounts.fk_student_discount_user' => 'f',
                'invoices.uq_invoice_number' => 'u',
                'invoices.chk_invoice_status' => 'c',
                'invoices.chk_invoice_amounts' => 'c',
                'invoices.chk_invoice_dates' => 'c',
                'invoices.chk_invoice_void' => 'c',
                'invoices.fk_invoice_student' => 'f',
                'invoices.fk_invoice_year' => 'f',
                'invoices.fk_invoice_creator' => 'f',
                'invoices.fk_invoice_voider' => 'f',
                'invoice_lines.chk_invoice_line_amounts' => 'c',
                'invoice_lines.fk_invoice_line_invoice' => 'f',
                'invoice_lines.fk_invoice_line_structure' => 'f',
                'invoice_lines.fk_invoice_line_category' => 'f',
                'payments.uq_receipt_number' => 'u',
                'payments.chk_payment_amount' => 'c',
                'payments.chk_payment_method' => 'c',
                'payments.fk_payment_student' => 'f',
                'payments.fk_payment_receiver' => 'f',
                'payment_allocations.chk_allocation_amount' => 'c',
                'payment_allocations.uq_allocation_pair' => 'u',
                'payment_allocations.fk_allocation_payment' => 'f',
                'payment_allocations.fk_allocation_invoice' => 'f',
                'refunds.uq_refund_number' => 'u',
                'refunds.chk_refund_amount' => 'c',
                'refunds.fk_refund_payment' => 'f',
                'refunds.fk_refund_invoice' => 'f',
                'refunds.fk_refund_user' => 'f',
                'ledger_entries.chk_ledger_type' => 'c',
                'ledger_entries.chk_ledger_direction' => 'c',
                'ledger_entries.chk_ledger_amount' => 'c',
                'ledger_entries.fk_ledger_student' => 'f',
                'ledger_entries.fk_ledger_invoice' => 'f',
                'ledger_entries.fk_ledger_payment' => 'f',
                'ledger_entries.fk_ledger_refund' => 'f',
            ],
            'indexes' => [
                'idx_fee_structure_grade',
                'idx_fee_structure_category',
                'idx_fee_assignment_structure',
                'idx_fee_assignment_user',
                'uq_student_discount',
                'idx_student_discount_year',
                'idx_student_discount_discount',
                'idx_student_discount_category',
                'idx_student_discount_user',
                'uq_invoice_period_active',
                'idx_invoice_year',
                'idx_invoice_creator',
                'idx_invoice_voider',
                'idx_invoice_due',
                'idx_invoice_line_invoice',
                'idx_invoice_line_structure',
                'idx_invoice_line_category',
                'idx_payment_student',
                'idx_payment_receiver',
                'idx_allocation_invoice',
                'idx_refund_payment',
                'idx_refund_invoice',
                'idx_refund_user',
                'idx_ledger_student',
                'idx_ledger_invoice',
                'idx_ledger_payment',
                'idx_ledger_refund',
            ],
            'triggers' => [
                ['ledger_entries', 'trg_protect_ledger', 'prevent_finance_mutation'],
                ['invoice_lines', 'trg_protect_invoice_lines', 'prevent_finance_mutation'],
                ['payments', 'trg_protect_payments', 'prevent_finance_mutation'],
                ['payment_allocations', 'trg_protect_allocations', 'prevent_finance_mutation'],
                ['refunds', 'trg_protect_refunds', 'prevent_finance_mutation'],
                ['invoices', 'trg_protect_invoice_removal', 'prevent_finance_mutation'],
                ['invoices', 'trg_guard_invoice_update', 'guard_invoice_update'],
                ['invoices', 'trg_check_invoice_lines_total', 'check_invoice_lines_total'],
                ['payment_allocations', 'trg_check_payment_allocation', 'check_payment_allocation'],
                ['refunds', 'trg_check_refund', 'check_refund'],
                ['invoices', 'trg_invoice_ledger_insert', 'post_invoice_ledger'],
                ['invoices', 'trg_invoice_ledger_void', 'post_invoice_ledger'],
                ['payments', 'trg_payment_ledger', 'post_payment_ledger'],
                ['refunds', 'trg_refund_ledger', 'post_refund_ledger'],
            ],
        ],
        'audit-v1' => [
            'files' => [
                '2026_11_28_000001_create_audit_logs_table.php',
            ],
            'tables' => [
                'audit_logs',
            ],
            'extensions' => [],
            'alter' => [
                'users',
                'roles',
                'role_user',
                'permission_role',
                'school_profile',
                'school_settings',
                'academic_years',
                'academic_terms',
                'educational_stages',
                'grade_levels',
                'class_sections',
                'subjects',
                'curriculum_subjects',
                'school_holidays',
                'rooms',
                'departments',
                'staff_positions',
                'teacher_class_assignments',
                'student_enrollments',
                'student_section_transfers',
                'students',
                'teachers',
                'guardians',
                'guardian_student',
                'staff_members',
                'admission_applications',
                'grading_scales',
                'grading_scale_bands',
                'assessment_types',
                'assessment_weights',
                'result_publications',
                'fee_categories',
                'fee_structures',
                'discounts',
                'student_fee_assignments',
                'student_discounts',
                'invoices',
                'payments',
                'refunds',
            ],
            'prerequisites' => [],
            'constraints' => [
                'audit_logs.chk_audit_values_object' => 'c',
            ],
            'indexes' => [
                'idx_audit_entity',
                'idx_audit_actor',
                'idx_audit_created',
            ],
            'triggers' => [
                ['audit_logs', 'trg_protect_audit_logs', 'prevent_audit_mutation'],
                ['users', 'trg_audit_users', 'record_audit_change'],
                ['roles', 'trg_audit_roles', 'record_audit_change'],
                ['role_user', 'trg_audit_role_user', 'record_audit_change'],
                ['permission_role', 'trg_audit_permission_role', 'record_audit_change'],
                ['school_profile', 'trg_audit_school_profile', 'record_audit_change'],
                ['school_settings', 'trg_audit_school_settings', 'record_audit_change'],
                ['academic_years', 'trg_audit_academic_years', 'record_audit_change'],
                ['academic_terms', 'trg_audit_academic_terms', 'record_audit_change'],
                ['educational_stages', 'trg_audit_educational_stages', 'record_audit_change'],
                ['grade_levels', 'trg_audit_grade_levels', 'record_audit_change'],
                ['class_sections', 'trg_audit_class_sections', 'record_audit_change'],
                ['subjects', 'trg_audit_subjects', 'record_audit_change'],
                ['curriculum_subjects', 'trg_audit_curriculum_subjects', 'record_audit_change'],
                ['school_holidays', 'trg_audit_school_holidays', 'record_audit_change'],
                ['rooms', 'trg_audit_rooms', 'record_audit_change'],
                ['departments', 'trg_audit_departments', 'record_audit_change'],
                ['staff_positions', 'trg_audit_staff_positions', 'record_audit_change'],
                ['teacher_class_assignments', 'trg_audit_teacher_class_assignments', 'record_audit_change'],
                ['student_enrollments', 'trg_audit_student_enrollments', 'record_audit_change'],
                ['student_section_transfers', 'trg_audit_student_section_transfers', 'record_audit_change'],
                ['students', 'trg_audit_students', 'record_audit_change'],
                ['teachers', 'trg_audit_teachers', 'record_audit_change'],
                ['guardians', 'trg_audit_guardians', 'record_audit_change'],
                ['guardian_student', 'trg_audit_guardian_student', 'record_audit_change'],
                ['staff_members', 'trg_audit_staff_members', 'record_audit_change'],
                ['admission_applications', 'trg_audit_admission_applications', 'record_audit_change'],
                ['grading_scales', 'trg_audit_grading_scales', 'record_audit_change'],
                ['grading_scale_bands', 'trg_audit_grading_scale_bands', 'record_audit_change'],
                ['assessment_types', 'trg_audit_assessment_types', 'record_audit_change'],
                ['assessment_weights', 'trg_audit_assessment_weights', 'record_audit_change'],
                ['result_publications', 'trg_audit_result_publications', 'record_audit_change'],
                ['fee_categories', 'trg_audit_fee_categories', 'record_audit_change'],
                ['fee_structures', 'trg_audit_fee_structures', 'record_audit_change'],
                ['discounts', 'trg_audit_discounts', 'record_audit_change'],
                ['student_fee_assignments', 'trg_audit_student_fee_assignments', 'record_audit_change'],
                ['student_discounts', 'trg_audit_student_discounts', 'record_audit_change'],
                ['invoices', 'trg_audit_invoices', 'record_audit_change'],
                ['payments', 'trg_audit_payments', 'record_audit_change'],
                ['refunds', 'trg_audit_refunds', 'record_audit_change'],
            ],
        ],
        'notifications-v1' => [
            'files' => [
                '2026_11_28_000002_create_notifications_table.php',
            ],
            'tables' => [
                'notifications',
            ],
            'extensions' => [],
            'alter' => [],
            'prerequisites' => [],
            'constraints' => [
                'notifications.uq_notifications_seq' => 'u',
                'notifications.chk_notifications_data_object' => 'c',
            ],
            'indexes' => [
                'idx_notifications_recipient',
                'uq_notifications_dedupe',
            ],
        ],
        'announcements-v1' => [
            'files' => [
                '2026_11_28_000003_create_announcements_tables.php',
            ],
            'tables' => [
                'announcements',
                'announcement_reads',
            ],
            'extensions' => [],
            'alter' => [],
            'references' => [
                'grade_levels',
                'class_sections',
                'users',
            ],
            'prerequisites' => [],
            'constraints' => [
                'announcements.chk_announcement_audience' => 'c',
                'announcements.chk_announcement_target' => 'c',
                'announcements.chk_announcement_window' => 'c',
                'announcements.chk_announcement_text' => 'c',
                'announcements.fk_announcement_grade' => 'f',
                'announcements.fk_announcement_section' => 'f',
                'announcements.fk_announcement_creator' => 'f',
                'announcement_reads.pk_announcement_reads' => 'p',
                'announcement_reads.fk_announcement_read_announcement' => 'f',
                'announcement_reads.fk_announcement_read_user' => 'f',
            ],
            'indexes' => [
                'idx_announcement_feed',
                'idx_announcement_grade',
                'idx_announcement_section',
                'idx_announcement_creator',
                'idx_announcement_read_user',
            ],
        ],
    ];

    public function handle(Migrator $migrator): int
    {
        $name = $this->argument('bundle');
        $bundle = self::BUNDLES[$name] ?? null;
        if ($bundle === null || ! $this->input->isInteractive()) {
            $this->error('Select an approved bundle and run the command interactively.');

            return self::FAILURE;
        }
        if (! class_exists(DatabaseSafetyGuard::class)) {
            $this->error('DatabaseSafetyGuard is unavailable. Use the test installation.');

            return self::FAILURE;
        }

        // Bundle declaration order is also the order in which bundles must be applied.
        $prior = array_slice(self::BUNDLES, 0, array_search($name, array_keys(self::BUNDLES), true));
        $phase = 'preflight';
        try {
            $files = $this->migrationFiles($bundle['files']);
            $connection = $this->verifiedConnection();
            $phase = 'read-only schema and history inspection';
            $complete = $connection->transaction(function () use ($connection, $prior, $bundle): bool {
                $connection->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
                $connection->statement('SET LOCAL row_security = off');
                $this->lockBundleExecution($connection);
                $complete = $this->completed($connection, $prior, $bundle);
                if (! $complete) {
                    $this->verifyPrerequisites($connection, $bundle);
                }

                return $complete;
            });
            if ($complete) {
                $this->info("Bundle {$name} is already applied. Read-only verification passed.");

                return self::SUCCESS;
            }

            $this->line('Verified PostgreSQL target: school_test_runner@127.0.0.1:5432/school_platform_test, schema public.');
            foreach ($bundle['files'] as $file) {
                $this->line($file);
            }
            if (! $this->confirm("Apply {$name} to school_platform_test?", false)) {
                $this->error('Migration was not confirmed.');

                return self::FAILURE;
            }

            $phase = 'guarded migration transaction';
            $this->requireCondition($connection === $this->verifiedConnection(), 'The database connection changed.');
            $connection->transaction(function () use ($connection, $migrator, $prior, $bundle, $files): void {
                $connection->statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED, READ WRITE');
                $connection->statement('SET LOCAL row_security = off');
                $this->lockBundleExecution($connection);
                $connection->statement('LOCK TABLE ONLY public.migrations IN SHARE ROW EXCLUSIVE MODE NOWAIT');
                $this->requireCondition(! $this->completed($connection, $prior, $bundle), 'The bundle state changed during confirmation.');
                $this->verifyPrerequisites($connection, $bundle);
                foreach ($bundle['alter'] as $table) {
                    // Table names are declared in the allowlist. Take DDL locks before running either migration.
                    $connection->statement("LOCK TABLE ONLY public.{$table} IN ACCESS EXCLUSIVE MODE NOWAIT");
                }
                $connection->statement("SET LOCAL lock_timeout = '5s'");
                $this->requireCondition($files === $this->migrationFiles($bundle['files']), 'The migration files changed during confirmation.');
                $migrator->usingConnection('pgsql', function () use ($migrator, $connection, $files): void {
                    $this->requireCondition(
                        $migrator->resolveConnection(null) === $connection && $migrator->getRepository()->getConnection() === $connection,
                        'Laravel resolved a different migration connection.',
                    );
                    $ran = $migrator->setOutput($this->output)->run(array_keys($files));
                    $this->requireCondition(array_values($ran) === array_keys($files), 'Laravel did not select the exact approved files.');
                });
                $this->requireCondition($this->completed($connection, $prior, $bundle), 'Post-migration verification failed.');
            });
        } catch (QueryException $exception) {
            $this->error("Stopped during {$phase}. PostgreSQL SQLSTATE: ".($exception->errorInfo[0] ?? 'unknown').'.');

            return self::FAILURE;
        } catch (ManuallyFailedException $exception) {
            throw $exception;
        } catch (Throwable) {
            $this->error("Stopped during {$phase}. Check the testing environment and database identity.");

            return self::FAILURE;
        }

        $this->info("Bundle {$name} was applied and verified.");

        return self::SUCCESS;
    }

    private function verifiedConnection(): Connection
    {
        DatabaseSafetyGuard::validateEnvironment($this->laravel->environment());
        $this->requireCondition(! $this->laravel->configurationIsCached() && config('database.default') === 'pgsql', 'Expected uncached testing configuration with pgsql as default.');
        $config = config('database.connections.pgsql', []);
        $supported = ['driver', 'url', 'host', 'port', 'database', 'username', 'password', 'charset',
            'prefix', 'prefix_indexes', 'search_path', 'sslmode', 'name'];
        $this->requireCondition(
            is_array($config) && array_diff(array_keys($config), $supported) === []
                && ($config['search_path'] ?? null) === 'public' && ($config['prefix'] ?? null) === ''
                && config('database.migrations.table') === 'migrations'
                && array_all(['PGHOSTADDR', 'PGSERVICE', 'PGSERVICEFILE', 'PGOPTIONS'], fn (string $key): bool => in_array(getenv($key), [false, ''], true)),
            'Unsafe PostgreSQL or migration repository configuration.',
        );
        DatabaseSafetyGuard::validateConfiguration($config);
        unset($config['url']); // Laravel removes the URL key when resolving a connection.
        $connection = DB::connection('pgsql');
        $this->requireCondition(
            $connection->getConfig() === ($config + ['name' => 'pgsql'])
                && $connection->getNameWithReadWriteType() === 'pgsql'
                && $connection->transactionLevel() === 0 && ! $connection->hasDirectConnection(),
            'An unexpected PostgreSQL connection or transaction is active.',
        );
        DatabaseSafetyGuard::check($this->laravel, force: true);
        $verified = $connection->scalar(<<<'SQL'
            SELECT host(inet_server_addr()) = '127.0.0.1'
                AND session_user = current_user AND current_schemas(false) = ARRAY['public']::name[]
                AND pg_my_temp_schema() = 0
                AND current_setting('is_superuser') = 'off'
                AND current_setting('server_version_num')::integer BETWEEN 180000 AND 189999
                AND NOT pg_is_in_recovery()
            SQL, [], false);
        $this->requireCondition($verified === true, 'Unexpected PostgreSQL 18 session or schema.');

        return $connection;
    }

    private function lockBundleExecution(Connection $connection): void
    {
        // Use the same transaction-scoped key for every incremental bundle.
        $locked = $connection->scalar('SELECT pg_try_advisory_xact_lock(184926221, 2301)', [], false);
        $this->requireCondition($locked === true, 'Another incremental migration is running.');
    }

    private function migrationFiles(array $names): array
    {
        $directory = realpath(database_path('migrations'));
        $this->requireCondition($directory !== false, 'The migration directory is missing.');
        $files = [];
        foreach ($names as $name) {
            $path = $directory.DIRECTORY_SEPARATOR.$name;
            $this->requireCondition(is_file($path) && realpath($path) === $path && ! is_link($path), 'An approved migration file is missing or redirected.');
            $hash = hash_file('sha256', $path);
            $this->requireCondition($hash !== false, 'An approved migration file could not be read.');
            $files[$path] = $hash;
        }

        return $files;
    }

    private function completed(Connection $connection, array $prior, array $bundle): bool
    {
        $batches = [SchoolTestMigrateCommand::EXPECTED_MIGRATION_FILES, ...array_column($prior, 'files')];
        $pendingHistory = [];
        foreach ($batches as $index => $files) {
            foreach ($files as $file) {
                $pendingHistory[] = [basename($file, '.php'), $index + 1];
            }
        }
        $appliedHistory = [...$pendingHistory, ...array_map(fn (string $file): array => [basename($file, '.php'), count($batches) + 1], $bundle['files'])];
        $history = $connection->table('public.migrations')->useWritePdo()->orderBy('id')->get(['migration', 'batch'])
            ->map(fn (object $row): array => [$row->migration, (int) $row->batch])->all();
        $this->requireCondition($history === $pendingHistory || $history === $appliedHistory, 'Unexpected or partial migration history.');
        $complete = $history === $appliedHistory;

        $tables = $connection->selectFromWriteConnection(<<<'SQL'
            SELECT c.relname FROM pg_catalog.pg_class c
            JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
            WHERE n.nspname = 'public' AND c.relkind IN ('r', 'p')
            ORDER BY c.relname
            SQL);
        $expectedTables = [...self::CORE_TABLES, ...array_merge(...array_column($prior, 'tables')), ...($complete ? $bundle['tables'] : [])];
        $actualTables = array_column($tables, 'relname');
        sort($actualTables, SORT_STRING);
        sort($expectedTables, SORT_STRING);
        $this->requireCondition($actualTables === $expectedTables, 'The public tables do not match the migration history.');
        foreach ($prior as $applied) {
            $this->verifyBundleObjects($connection, $applied, true);
        }
        $this->verifyBundleObjects($connection, $bundle, $complete);

        return $complete;
    }

    private function verifyBundleObjects(Connection $connection, array $bundle, bool $complete): void
    {
        $constraints = $connection->selectFromWriteConnection(<<<'SQL'
            SELECT r.relname || '.' || c.conname AS name, c.contype, c.convalidated AND c.conenforced
                AND (c.contype NOT IN ('u', 'x') OR (i.indisvalid AND i.indisready)) AS valid
            FROM pg_catalog.pg_constraint c
            JOIN pg_catalog.pg_class r ON r.oid = c.conrelid
            JOIN pg_catalog.pg_namespace n ON n.oid = r.relnamespace
            LEFT JOIN pg_catalog.pg_index i ON i.indexrelid = c.conindid
            WHERE n.nspname = 'public'
            SQL);
        $allowed = $bundle['prerequisites'] + $bundle['constraints'];
        $observed = array_intersect_key(array_column($constraints, null, 'name'), $allowed);
        $types = array_map(fn (object $constraint): ?string => $constraint->valid === true ? $constraint->contype : null, $observed);
        $expected = $complete ? $allowed : $bundle['prerequisites'];
        ksort($types);
        ksort($expected);
        $this->requireCondition($types === $expected, 'The bundle constraints do not match the migration history.');

        $indexes = $connection->selectFromWriteConnection(<<<'SQL'
            SELECT c.relname, c.relkind, i.indisvalid AND i.indisready AS valid
            FROM pg_catalog.pg_class c
            JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
            LEFT JOIN pg_catalog.pg_index i ON i.indexrelid = c.oid
            WHERE n.nspname = 'public'
            SQL);
        $relations = array_column($indexes, null, 'relname');
        foreach ($bundle['tables'] as $relation) {
            $this->requireCondition(
                $complete ? ($relations[$relation]->relkind ?? null) === 'r' : ! isset($relations[$relation]),
                'Unexpected bundle relation.',
            );
        }
        foreach ($bundle['indexes'] as $index) {
            $this->requireCondition(
                $complete ? ($relations[$index]->valid ?? null) === true : ! isset($relations[$index]),
                'Unexpected or invalid bundle index.',
            );
        }
        $triggers = $bundle['triggers'] ?? [];
        if (isset($bundle['trigger'])) {
            $triggers[] = [...$bundle['trigger'], $bundle['function']];
        }
        foreach ($triggers as [$table, $triggerName, $functionName]) {
            $this->verifyBundleTrigger($connection, $table, $triggerName, $functionName, $complete);
        }
    }

    private function verifyBundleTrigger(Connection $connection, string $table, string $triggerName, string $functionName, bool $complete): void
    {
        $signature = 'public.'.$functionName.'()';
        $function = $connection->scalar('SELECT to_regprocedure(?) IS NOT NULL', [$signature], false);
        $trigger = $connection->scalar(<<<'SQL'
            SELECT EXISTS (
                SELECT FROM pg_catalog.pg_trigger
                WHERE tgrelid = to_regclass(?) AND tgfoid = to_regprocedure(?) AND tgname = ? AND tgenabled = 'O' AND NOT tgisinternal
            )
            SQL, ['public.'.$table, $signature, $triggerName], false);
        $this->requireCondition($function === $complete && $trigger === $complete, 'The bundle function or trigger does not match the migration history.');
    }

    private function verifyPrerequisites(Connection $connection, array $bundle): void
    {
        $extensions = array_column($connection->selectFromWriteConnection('SELECT extname FROM pg_catalog.pg_extension'), 'extname');
        $this->requireCondition(array_diff($bundle['extensions'], $extensions) === [], 'A required PostgreSQL extension is missing.');
        $allowed = $connection->scalar(<<<'SQL'
            SELECT has_database_privilege(current_database(), 'CONNECT')
                AND has_schema_privilege('public', 'USAGE')
                AND has_schema_privilege('public', 'CREATE')
                AND has_language_privilege('plpgsql', 'USAGE')
                AND has_table_privilege('public.migrations', 'SELECT')
                AND has_table_privilege('public.migrations', 'INSERT')
                AND has_table_privilege('public.migrations', 'MAINTAIN,UPDATE,DELETE,TRUNCATE')
                AND has_sequence_privilege(pg_get_serial_sequence('public.migrations', 'id'), 'USAGE,UPDATE')
                AND NOT current_setting('default_transaction_read_only')::boolean
            SQL, [], false);
        $this->requireCondition($allowed === true, 'Required schema, language or migration repository privileges are unavailable.');
        foreach ($bundle['alter'] as $table) {
            $allowed = $connection->scalar(<<<'SQL'
                SELECT pg_has_role(c.relowner, 'USAGE') AND has_table_privilege(c.oid, 'REFERENCES')
                FROM pg_catalog.pg_class c WHERE c.oid = to_regclass(?)
                SQL, ['public.'.$table], false);
            $this->requireCondition($allowed === true, "Required ownership or REFERENCES privilege is unavailable for {$table}.");
        }
        foreach ($bundle['references'] ?? [] as $table) {
            $allowed = $connection->scalar("SELECT has_table_privilege(CAST(? AS text), 'REFERENCES')", ['public.'.$table], false);
            $this->requireCondition($allowed === true, "Required REFERENCES privilege is unavailable for {$table}.");
        }
    }

    private function requireCondition(bool $condition, string $message): void
    {
        if (! $condition) {
            $this->fail($message);
        }
    }
}
