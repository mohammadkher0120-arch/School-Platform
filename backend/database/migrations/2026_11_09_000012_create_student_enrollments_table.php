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
        Schema::create('student_enrollments', function (Blueprint $table) {
            $table->id();

            // Student and Academic Scope
            $table->foreignId('student_id');
            $table->foreignId('academic_year_id');
            $table->foreignId('grade_level_id');
            $table->foreignId('class_section_id');

            // Timeline & Lifecycle
            $table->date('enrollment_date');
            $table->date('end_date')->nullable();
            $table->string('enrollment_type', 30);
            $table->string('status', 30)->default('active');
            $table->text('notes')->nullable();

            // Audit Timestamps with Timezone (PostgreSQL TIMESTAMPTZ)
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            // 1. Foreign Key: Student reference
            $table->foreign('student_id', 'fk_se_student')
                  ->references('id')
                  ->on('students')
                  ->restrictOnDelete();

            // 2. Three-column Composite Foreign Key: Section, Year, and Grade consistency
            // Strictly verifies that the assigned class section matches BOTH the declared academic year and grade level.
            $table->foreign(
                ['class_section_id', 'academic_year_id', 'grade_level_id'],
                'fk_se_section_year_grade'
            )->references(['id', 'academic_year_id', 'grade_level_id'])
             ->on('class_sections')
             ->restrictOnDelete();

            // 3. Composite Unique Constraint: Required target for future student_section_transfers
            // Allows future transfer foreign keys to mathematically bind source and destination enrollments
            // to the exact same student, academic year, and section.
            $table->unique(
                ['id', 'student_id', 'academic_year_id', 'class_section_id'],
                'uq_student_enrollments_ref'
            );

            // Performance Indexes for Frequent Queries
            $table->index('student_id', 'idx_se_student_id');
            $table->index(['class_section_id', 'status'], 'idx_se_section_status');
        });

        // Basic Check Constraints
        DB::statement("ALTER TABLE student_enrollments ADD CONSTRAINT chk_se_status CHECK (status IN ('active', 'transferred', 'withdrawn', 'promoted', 'retained', 'graduated', 'suspended'));");
        DB::statement("ALTER TABLE student_enrollments ADD CONSTRAINT chk_se_enrollment_type CHECK (enrollment_type IN ('regular', 'new_admission', 'transfer_internal', 'transfer_external', 're_enrollment', 'repeater'));");
        DB::statement('ALTER TABLE student_enrollments ADD CONSTRAINT chk_se_dates CHECK (end_date IS NULL OR end_date >= enrollment_date);');

        // Partial Unique Index: Enforces at most ONE ACTIVE enrollment per student per academic year,
        // while cleanly permitting multiple historical/archived enrollments (e.g. transferred, withdrawn) in the same year.
        DB::statement("CREATE UNIQUE INDEX idx_student_enrollments_single_active ON student_enrollments (student_id, academic_year_id) WHERE status = 'active';");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('student_enrollments');
    }
};
