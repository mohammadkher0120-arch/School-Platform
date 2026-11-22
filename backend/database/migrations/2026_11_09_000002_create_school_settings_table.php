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
        Schema::create('school_settings', function (Blueprint $table) {
            $table->id();

            // Unique key for the setting (e.g., 'academic.terms_count', 'attendance.enable_sms')
            $table->string('key', 100)->unique();

            // Native PostgreSQL JSONB payload to store scalar or complex configurations
            $table->jsonb('value')->nullable();

            // Value data type hint for casting (string, boolean, integer, float, json, array)
            $table->string('type', 30)->default('string');

            // Logical grouping/module (e.g., 'general', 'academic', 'attendance', 'portal')
            $table->string('group', 50)->default('general')->index();

            // Visibility & Protection Flags (is_public is unindexed: small table, avoids speculative indexing)
            $table->boolean('is_public')->default(false);
            $table->boolean('is_system')->default(false);

            // Setting documentation / description for school administrators
            $table->text('description')->nullable();

            // Audit Timestamps with Timezone (PostgreSQL TIMESTAMPTZ NOT NULL)
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
        });

        // PostgreSQL 18 Specific Constraint: Enforce valid setting type values
        // Reason for DB::statement: Laravel Blueprint lacks a native method for CHECK constraints.
        DB::statement("ALTER TABLE school_settings ADD CONSTRAINT chk_school_settings_type CHECK (type IN ('string', 'boolean', 'integer', 'float', 'json', 'array'));");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('school_settings');
    }
};
