<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('school_profile', function (Blueprint $table) {
            // Singleton Primary Key: defaults to 1, constrained to 1 at the database level
            $table->unsignedSmallInteger('id')->default(1)->primary();

            // School Identity & Naming
            $table->string('name', 200);
            $table->string('code', 50)->nullable()->unique();
            $table->string('legal_name', 255)->nullable();
            $table->smallInteger('establishment_year')->nullable();

            // Contact & Web Presence
            $table->string('email', 255)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('website', 255)->nullable();

            // Location & Address (neutral, international format)
            $table->text('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state_province', 100)->nullable();
            $table->char('country_code', 2)->nullable(); // ISO 3166-1 alpha-2
            $table->string('postal_code', 20)->nullable();

            // Branding & Assets
            $table->string('logo_path', 255)->nullable();

            // Localization & System Defaults (neutral defaults, not country-specific)
            $table->string('timezone', 50)->default('UTC');
            $table->char('currency_code', 3)->nullable(); // ISO 4217 (e.g., USD, EUR, SAR)
            $table->string('locale', 10)->default('ar');

            // Institutional & Regulatory Registration (generic, optional)
            $table->string('tax_number', 50)->nullable();
            $table->string('license_number', 100)->nullable();

            // Operational Status
            $table->boolean('is_active')->default(true);

            // Audit Timestamps with Timezone (PostgreSQL TIMESTAMPTZ NOT NULL)
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
        });

        // PostgreSQL 18 Specific Constraint: Enforce singleton pattern (at most one school profile row)
        // Reason for DB::statement: Laravel Blueprint lacks a native method for CHECK constraints.
        // This check constraint mathematically guarantees that no record with id != 1 can be inserted,
        // while the PRIMARY KEY constraint guarantees that id = 1 can exist at most once.
        DB::statement('ALTER TABLE school_profile ADD CONSTRAINT chk_school_profile_singleton CHECK (id = 1);');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('school_profile');
    }
};
