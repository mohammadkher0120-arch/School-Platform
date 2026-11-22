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
        Schema::create('student_section_transfers', function (Blueprint $table) {
            $table->id();

            // Scope and Entity References
            $table->foreignId('student_id');
            $table->foreignId('academic_year_id');
            $table->foreignId('from_enrollment_id');
            $table->foreignId('to_enrollment_id');
            $table->foreignId('from_class_section_id');
            $table->foreignId('to_class_section_id');

            // Transfer Audit Metadata
            $table->date('transfer_date');
            $table->text('reason')->nullable();
            $table->foreignId('transferred_by_user_id')
                  ->constrained('users')
                  ->restrictOnDelete();

            // Append-only audit timestamp (no updated_at or deleted_at)
            $table->timestampTz('created_at')->useCurrent();

            // 1. Composite Foreign Key: Source enrollment verification
            // Enforces that from_enrollment belongs to the exact declared student, academic year, and source section.
            $table->foreign(
                ['from_enrollment_id', 'student_id', 'academic_year_id', 'from_class_section_id'],
                'fk_sst_from_enrollment'
            )->references(['id', 'student_id', 'academic_year_id', 'class_section_id'])
             ->on('student_enrollments')
             ->restrictOnDelete();

            // 2. Composite Foreign Key: Destination enrollment verification
            // Enforces that to_enrollment belongs to the exact declared student, academic year, and destination section.
            $table->foreign(
                ['to_enrollment_id', 'student_id', 'academic_year_id', 'to_class_section_id'],
                'fk_sst_to_enrollment'
            )->references(['id', 'student_id', 'academic_year_id', 'class_section_id'])
             ->on('student_enrollments')
             ->restrictOnDelete();

            // Uniqueness constraints ensuring linear, unbranching transfer history:
            // A source enrollment can only be transferred out once, and a destination enrollment can only be produced once.
            $table->unique('from_enrollment_id', 'uq_sst_from_enrollment');
            $table->unique('to_enrollment_id', 'uq_sst_to_enrollment');

            // Performance Indexes for Audit Lookups
            $table->index(['student_id', 'transfer_date'], 'idx_sst_student_date');
            $table->index('academic_year_id', 'idx_sst_academic_year');
        });

        // Integrity Check Constraints: Prevent self-transfers
        DB::statement('ALTER TABLE student_section_transfers ADD CONSTRAINT chk_sst_different_enrollments CHECK (from_enrollment_id <> to_enrollment_id);');
        DB::statement('ALTER TABLE student_section_transfers ADD CONSTRAINT chk_sst_different_sections CHECK (from_class_section_id <> to_class_section_id);');

        // PostgreSQL Trigger-Based Immutability Protection:
        // Rejects all UPDATE, DELETE, and TRUNCATE operations at the database engine level.
        DB::statement("
            CREATE OR REPLACE FUNCTION trg_prevent_sst_mutation()
            RETURNS TRIGGER AS $$
            BEGIN
                RAISE EXCEPTION 'student_section_transfers is an immutable append-only audit log. Modifications and deletions are strictly prohibited.'
                    USING ERRCODE = 'integrity_constraint_violation';
            END;
            $$ LANGUAGE plpgsql;
        ");

        // Row-level trigger for UPDATE and DELETE
        DB::statement("
            CREATE TRIGGER trg_protect_sst_row_mutation
            BEFORE UPDATE OR DELETE ON student_section_transfers
            FOR EACH ROW
            EXECUTE FUNCTION trg_prevent_sst_mutation();
        ");

        // Statement-level trigger for TRUNCATE
        DB::statement("
            CREATE TRIGGER trg_protect_sst_stmt_truncate
            BEFORE TRUNCATE ON student_section_transfers
            FOR EACH STATEMENT
            EXECUTE FUNCTION trg_prevent_sst_mutation();
        ");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Drop triggers and trigger function first
        DB::statement('DROP TRIGGER IF EXISTS trg_protect_sst_stmt_truncate ON student_section_transfers;');
        DB::statement('DROP TRIGGER IF EXISTS trg_protect_sst_row_mutation ON student_section_transfers;');
        DB::statement('DROP FUNCTION IF EXISTS trg_prevent_sst_mutation();');

        // Drop the audit table
        Schema::dropIfExists('student_section_transfers');
    }
};
