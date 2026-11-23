<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Singleton numeric ranges give built-in GiST equality without the btree_gist extension.
        DB::statement(<<<'SQL'
            ALTER TABLE public.academic_years ADD CONSTRAINT ex_academic_years_no_overlap
                EXCLUDE USING gist (daterange(start_date, end_date, '[]') WITH &&)
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE public.academic_terms ADD CONSTRAINT ex_academic_terms_no_overlap
                EXCLUDE USING gist (
                    numrange(academic_year_id::numeric, academic_year_id::numeric, '[]') WITH &&,
                    daterange(start_date, end_date, '[]') WITH &&
                )
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE public.academic_terms DROP CONSTRAINT ex_academic_terms_no_overlap');
        DB::statement('ALTER TABLE public.academic_years DROP CONSTRAINT ex_academic_years_no_overlap');
    }
};
