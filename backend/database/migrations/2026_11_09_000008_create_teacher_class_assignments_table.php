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
        Schema::create('teacher_class_assignments', function (Blueprint $table) {
            $table->id();

            // Scope and Entity References
            $table->foreignId('academic_year_id');
            $table->foreignId('grade_level_id');
            $table->foreignId('class_section_id');
            $table->foreignId('subject_id');
            $table->foreignId('teacher_id');
            $table->foreignId('academic_term_id')->nullable();

            // Pedagogical Role in Class
            $table->string('role_in_class', 30)->default('lead');

            // Assignment Timeline & Status
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->boolean('is_active')->default(true);

            // Audit Timestamps with Timezone (PostgreSQL TIMESTAMPTZ)
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            // 1. Composite Foreign Key: Section, Year, and Grade consistency
            // Prevents assigning a teacher to a section inconsistent with the declared academic year or grade level.
            $table->foreign(
                ['class_section_id', 'academic_year_id', 'grade_level_id'],
                'fk_tca_section_year_grade'
            )->references(['id', 'academic_year_id', 'grade_level_id'])
             ->on('class_sections')
             ->restrictOnDelete();

            // 2. Composite Foreign Key: Annual Curriculum Compatibility
            // Prevents assigning a subject that is not formally part of the curriculum for that grade and year.
            $table->foreign(
                ['academic_year_id', 'grade_level_id', 'subject_id'],
                'fk_tca_curriculum'
            )->references(['academic_year_id', 'grade_level_id', 'subject_id'])
             ->on('curriculum_subjects')
             ->restrictOnDelete();

            // 3. Composite Foreign Key: Optional Academic Term consistency
            // If academic_term_id is provided, verifies that it belongs to the declared academic year.
            // When academic_term_id is NULL (representing a full-year assignment), MATCH SIMPLE passes.
            $table->foreign(
                ['academic_term_id', 'academic_year_id'],
                'fk_tca_term_year'
            )->references(['id', 'academic_year_id'])
             ->on('academic_terms')
             ->restrictOnDelete();

            // 4. Foreign Key: Teacher reference (independent of user authentication account)
            $table->foreign('teacher_id', 'fk_tca_teacher')
                  ->references('id')
                  ->on('teachers')
                  ->restrictOnDelete();

            // Performance Indexes for Frequent Queries
            $table->index(['class_section_id', 'subject_id'], 'idx_tca_section_subject');
            $table->index('teacher_id', 'idx_tca_teacher');
        });

        // Basic Check Constraints
        DB::statement('ALTER TABLE teacher_class_assignments ADD CONSTRAINT chk_tca_dates CHECK (end_date IS NULL OR end_date >= start_date);');
        DB::statement("ALTER TABLE teacher_class_assignments ADD CONSTRAINT chk_tca_role CHECK (role_in_class IN ('lead', 'co_teacher', 'assistant', 'substitute'));");

        // Duplicate-Detection Constraint:
        // Uses PostgreSQL 15+ NULLS NOT DISTINCT to prevent exact duplicate assignment records even when academic_term_id is NULL (annual assignments),
        // while preserving legitimate historical reassignments (different start_date, role, or teacher).
        DB::statement('ALTER TABLE teacher_class_assignments ADD CONSTRAINT uq_tca_prevent_exact_duplicate UNIQUE NULLS NOT DISTINCT (class_section_id, subject_id, teacher_id, academic_term_id, role_in_class, start_date);');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('teacher_class_assignments');
    }
};
