<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION public.prevent_attendance_correction_mutation() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'Attendance correction history cannot be removed or overwritten.' USING ERRCODE = '23000';
            END;
            $$;

            CREATE TRIGGER trg_protect_attendance_corrections
                BEFORE UPDATE OR DELETE OR TRUNCATE ON public.student_attendance_corrections
                FOR EACH STATEMENT EXECUTE FUNCTION public.prevent_attendance_correction_mutation();

            -- A session must keep describing the exact timetable lesson it was created from.
            ALTER TABLE public.weekly_timetable_entries ADD CONSTRAINT uq_timetable_attendance_scope UNIQUE
                (id, academic_year_id, academic_term_id, class_section_id, teacher_class_assignment_id,
                 teacher_id, subject_id, school_period_id, start_time, end_time);

            ALTER TABLE public.attendance_sessions ADD CONSTRAINT fk_attendance_session_lesson FOREIGN KEY
                (weekly_timetable_entry_id, academic_year_id, academic_term_id, class_section_id, teacher_class_assignment_id,
                 teacher_id, subject_id, school_period_id, start_time, end_time)
                REFERENCES public.weekly_timetable_entries
                (id, academic_year_id, academic_term_id, class_section_id, teacher_class_assignment_id,
                 teacher_id, subject_id, school_period_id, start_time, end_time)
                ON DELETE RESTRICT;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE public.attendance_sessions DROP CONSTRAINT fk_attendance_session_lesson;
            ALTER TABLE public.weekly_timetable_entries DROP CONSTRAINT uq_timetable_attendance_scope;
            DROP TRIGGER trg_protect_attendance_corrections ON public.student_attendance_corrections;
            DROP FUNCTION public.prevent_attendance_correction_mutation();
            SQL);
    }
};
