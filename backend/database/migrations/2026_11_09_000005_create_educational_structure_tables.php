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
        // 1. Educational Stages Table
        Schema::create('educational_stages', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name_ar', 100);
            $table->string('name_en', 100)->nullable();
            $table->smallInteger('display_order');
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
        });

        DB::statement('ALTER TABLE educational_stages ADD CONSTRAINT chk_educational_stages_display_order CHECK (display_order > 0);');

        // 2. Grade Levels Table
        Schema::create('grade_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('educational_stage_id')->constrained('educational_stages')->restrictOnDelete();
            $table->string('code', 50);
            $table->string('name_ar', 100);
            $table->string('name_en', 100)->nullable();
            $table->smallInteger('level_order');
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            // Uniqueness constraints within the educational stage
            $table->unique(['educational_stage_id', 'code'], 'uq_grade_levels_stage_code');
            $table->unique(['educational_stage_id', 'level_order'], 'uq_grade_levels_stage_order');
        });

        DB::statement('ALTER TABLE grade_levels ADD CONSTRAINT chk_grade_levels_level_order CHECK (level_order > 0);');

        // 3. Class Sections Table
        Schema::create('class_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('grade_level_id')->constrained('grade_levels')->restrictOnDelete();
            $table->string('section_code', 50);
            $table->string('name_ar', 100);
            $table->string('name_en', 100)->nullable();
            $table->smallInteger('capacity')->nullable();
            $table->string('room_number', 50)->nullable();
            $table->string('gender', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            // Prevent duplicate section code for the same grade and academic year
            $table->unique(['academic_year_id', 'grade_level_id', 'section_code'], 'uq_class_sections_year_grade_code');

            // Composite unique constraint required for future teacher class assignments and enrollments
            $table->unique(['id', 'academic_year_id', 'grade_level_id'], 'uq_class_sections_id_year_grade');

            // Composite unique constraint required for future student enrollments
            $table->unique(['id', 'academic_year_id'], 'uq_class_sections_id_year');
        });

        DB::statement('ALTER TABLE class_sections ADD CONSTRAINT chk_class_sections_capacity CHECK (capacity IS NULL OR capacity > 0);');
        DB::statement("ALTER TABLE class_sections ADD CONSTRAINT chk_class_sections_gender CHECK (gender IS NULL OR gender IN ('boys', 'girls', 'mixed'));");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Drop tables in reverse foreign-key dependency order
        Schema::dropIfExists('class_sections');
        Schema::dropIfExists('grade_levels');
        Schema::dropIfExists('educational_stages');
    }
};
