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
        // 1. Subjects Catalog Table
        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name_ar', 150);
            $table->string('name_en', 150)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
        });

        // 2. Annual Curriculum Subjects Table
        Schema::create('curriculum_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('grade_level_id')->constrained('grade_levels')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->smallInteger('weekly_periods')->nullable();
            $table->boolean('is_elective')->default(false);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            // Mandatory composite unique constraint: prevents duplicate subject assignment per grade/year,
            // and acts as the target for future teacher_class_assignments composite foreign key.
            $table->unique(
                ['academic_year_id', 'grade_level_id', 'subject_id'],
                'uq_curriculum_subjects_year_grade_subject'
            );
        });

        DB::statement('ALTER TABLE curriculum_subjects ADD CONSTRAINT chk_curriculum_subjects_weekly_periods CHECK (weekly_periods IS NULL OR weekly_periods > 0);');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Drop child table first to satisfy foreign-key dependencies
        Schema::dropIfExists('curriculum_subjects');
        Schema::dropIfExists('subjects');
    }
};
