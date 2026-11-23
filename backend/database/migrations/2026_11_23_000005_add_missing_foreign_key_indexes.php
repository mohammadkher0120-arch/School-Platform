<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const INDEXES = [
        'idx_se_year_id' => 'student_enrollments (academic_year_id, id)',
        'idx_se_grade' => 'student_enrollments (grade_level_id)',
        'idx_class_sections_grade' => 'class_sections (grade_level_id)',
        'idx_curriculum_grade' => 'curriculum_subjects (grade_level_id)',
        'idx_curriculum_subject' => 'curriculum_subjects (subject_id)',
        'idx_tca_curriculum' => 'teacher_class_assignments (academic_year_id, grade_level_id, subject_id)',
        'idx_tca_term' => 'teacher_class_assignments (academic_term_id) WHERE academic_term_id IS NOT NULL',
        'idx_attendance_session_assignment' => 'attendance_sessions (teacher_class_assignment_id)',
        'idx_attendance_session_period' => 'attendance_sessions (school_period_id)',
        'idx_attendance_session_recorder' => 'attendance_sessions (recorded_by_user_id)',
        'idx_attendance_record_recorder' => 'student_attendance_records (recorded_by_user_id)',
        'idx_attendance_correction_actor' => 'student_attendance_corrections (corrected_by_user_id)',
        'idx_student_marks_recorder' => 'student_marks (recorded_by_user_id)',
        'idx_student_mark_corrections_actor' => 'student_mark_corrections (corrected_by_user_id)',
        'idx_sst_transferred_by' => 'student_section_transfers (transferred_by_user_id)',
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $name => $definition) {
            DB::statement("CREATE INDEX {$name} ON public.{$definition}");
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::INDEXES) as $name) {
            DB::statement("DROP INDEX public.{$name}");
        }
    }
};
