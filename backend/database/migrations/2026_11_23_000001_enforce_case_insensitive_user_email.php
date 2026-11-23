<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Refuse to build the index over existing case-variant duplicates. The message carries no email address.
        $duplicates = DB::scalar(<<<'SQL'
            SELECT count(*) FROM (
                SELECT 1 FROM public.users GROUP BY lower(email) HAVING count(*) > 1
            ) AS duplicate_emails
            SQL);

        if ((int) $duplicates > 0) {
            throw new RuntimeException(
                "Cannot enforce case-insensitive user emails: {$duplicates} email address(es) differ only by letter case. Resolve them first."
            );
        }

        DB::statement('CREATE UNIQUE INDEX uq_users_email_lower ON public.users (lower(email))');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX public.uq_users_email_lower');
    }
};
