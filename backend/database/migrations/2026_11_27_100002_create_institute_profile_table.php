<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The single profile row of the institute this deployment serves.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE institute_profile (
                id smallint PRIMARY KEY DEFAULT 1,
                name varchar(200) NOT NULL,
                logo_path varchar(255),
                phone varchar(30),
                email varchar(254),
                address varchar(500),
                currency_code char(3) NOT NULL DEFAULT 'USD',
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT chk_institute_profile_singleton CHECK (id = 1),
                CONSTRAINT chk_institute_profile_currency CHECK (currency_code ~ '^[A-Z]{3}$')
            );
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE institute_profile');
    }
};
