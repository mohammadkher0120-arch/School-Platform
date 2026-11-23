<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE public.teacher_class_assignments
                ADD CONSTRAINT ex_tca_single_active_lead EXCLUDE USING gist (
                    numrange(class_section_id::numeric, class_section_id::numeric, '[]') WITH &&,
                    numrange(subject_id::numeric, subject_id::numeric, '[]') WITH &&,
                    daterange(start_date, end_date, '[]') WITH &&
                ) WHERE (role_in_class = 'lead' AND is_active);

            CREATE FUNCTION public.check_tca_calendar_bounds() RETURNS trigger
            LANGUAGE plpgsql AS $$
            DECLARE
                bounds_start date;
                bounds_end date;
            BEGIN
                IF NEW.academic_term_id IS NULL THEN
                    SELECT start_date, end_date INTO bounds_start, bounds_end FROM public.academic_years WHERE id = NEW.academic_year_id;
                ELSE
                    SELECT start_date, end_date INTO bounds_start, bounds_end FROM public.academic_terms
                        WHERE id = NEW.academic_term_id AND academic_year_id = NEW.academic_year_id;
                END IF;
                -- A missing year or a term of another year is reported by the foreign keys, not here.
                IF bounds_start IS NULL THEN
                    RETURN NEW;
                END IF;
                IF NEW.start_date < bounds_start OR NEW.start_date > bounds_end
                    OR (NEW.end_date IS NOT NULL AND NEW.end_date > bounds_end)
                THEN
                    RAISE EXCEPTION 'The assignment dates must fall within the academic year or term.'
                        USING ERRCODE = '23514', CONSTRAINT = 'chk_tca_calendar_bounds';
                END IF;
                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER trg_tca_calendar_bounds
                BEFORE INSERT OR UPDATE OF academic_year_id, academic_term_id, start_date, end_date ON public.teacher_class_assignments
                FOR EACH ROW EXECUTE FUNCTION public.check_tca_calendar_bounds();

            CREATE FUNCTION public.check_tca_timetable_coverage() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                IF EXISTS (
                    SELECT 1 FROM public.weekly_timetable_entries e
                    WHERE e.teacher_class_assignment_id = NEW.id
                        AND (
                            NOT NEW.is_active
                            OR (NEW.academic_term_id IS NOT NULL AND NEW.academic_term_id <> e.academic_term_id)
                            OR NEW.start_date > e.term_start_date + ((e.weekday - EXTRACT(ISODOW FROM e.term_start_date)::integer + 7) % 7)
                            OR NEW.end_date < e.term_end_date - ((EXTRACT(ISODOW FROM e.term_end_date)::integer - e.weekday + 7) % 7)
                        )
                ) THEN
                    RAISE EXCEPTION 'The assignment change would leave scheduled lessons uncovered.'
                        USING ERRCODE = '23514', CONSTRAINT = 'chk_tca_timetable_coverage';
                END IF;
                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER trg_tca_timetable_coverage
                BEFORE UPDATE OF is_active, academic_term_id, start_date, end_date ON public.teacher_class_assignments
                FOR EACH ROW EXECUTE FUNCTION public.check_tca_timetable_coverage();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER trg_tca_timetable_coverage ON public.teacher_class_assignments;
            DROP FUNCTION public.check_tca_timetable_coverage();
            DROP TRIGGER trg_tca_calendar_bounds ON public.teacher_class_assignments;
            DROP FUNCTION public.check_tca_calendar_bounds();
            ALTER TABLE public.teacher_class_assignments DROP CONSTRAINT ex_tca_single_active_lead;
            SQL);
    }
};
