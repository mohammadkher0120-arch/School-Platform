<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Existing accounts stay enabled. Disabled accounts are rejected by the authentication layer.
        DB::statement('ALTER TABLE public.users ADD COLUMN is_active boolean NOT NULL DEFAULT true');
        DB::statement('CREATE INDEX idx_users_is_active ON public.users (is_active) WHERE NOT is_active');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX public.idx_users_is_active');
        DB::statement('ALTER TABLE public.users DROP COLUMN is_active');
    }
};
