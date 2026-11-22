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
        // 1. Academic Years Table
        Schema::create('academic_years', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('is_current')->default(false);
            $table->boolean('is_locked')->default(false);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
        });

        // PostgreSQL 18 Constraints for academic_years
        DB::statement('ALTER TABLE academic_years ADD CONSTRAINT chk_academic_years_dates CHECK (end_date > start_date);');
        DB::statement('CREATE UNIQUE INDEX idx_academic_years_single_current ON academic_years (is_current) WHERE is_current = true;');

        // 2. Academic Terms Table
        Schema::create('academic_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->string('name_ar', 100);
            $table->string('name_en', 100)->nullable();
            $table->smallInteger('term_order');
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('is_current')->default(false);
            $table->boolean('is_locked')->default(false);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            // Prevent duplicate term order within the same academic year
            $table->unique(['academic_year_id', 'term_order'], 'uq_academic_terms_year_order');

            // Composite unique constraint required for future composite foreign key references
            $table->unique(['id', 'academic_year_id'], 'uq_academic_terms_id_year');
        });

        // PostgreSQL 18 Constraints for academic_terms
        DB::statement('ALTER TABLE academic_terms ADD CONSTRAINT chk_academic_terms_dates CHECK (end_date > start_date);');
        DB::statement('ALTER TABLE academic_terms ADD CONSTRAINT chk_academic_terms_order_positive CHECK (term_order > 0);');
        DB::statement('CREATE UNIQUE INDEX idx_academic_terms_single_current_per_year ON academic_terms (academic_year_id) WHERE is_current = true;');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Drop child table first to satisfy foreign-key dependencies
        Schema::dropIfExists('academic_terms');
        Schema::dropIfExists('academic_years');
    }
};
