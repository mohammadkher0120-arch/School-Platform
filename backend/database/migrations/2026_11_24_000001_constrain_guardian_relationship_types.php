<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TYPES = ['father', 'mother', 'legal_guardian', 'brother', 'sister', 'uncle', 'aunt', 'grandfather', 'grandmother', 'other'];

    public function up(): void
    {
        $list = "'".implode("', '", self::TYPES)."'";

        // Free-text values entered before this constraint become the explicit catch-all type.
        DB::statement("UPDATE public.guardian_student SET relationship_type = 'other' WHERE relationship_type NOT IN ({$list})");
        DB::statement("ALTER TABLE public.guardian_student ADD CONSTRAINT chk_guardian_student_relationship CHECK (relationship_type IN ({$list}))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE public.guardian_student DROP CONSTRAINT IF EXISTS chk_guardian_student_relationship');
    }
};
