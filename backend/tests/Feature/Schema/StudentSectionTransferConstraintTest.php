<?php

namespace Tests\Feature\Schema;

use Illuminate\Support\Facades\DB;
use Tests\Support\PostgresSchemaInvariantTestCase;

class StudentSectionTransferConstraintTest extends PostgresSchemaInvariantTestCase
{
    /**
     * Confirms that a valid, coherent student section transfer record can be created.
     */
    public function test_allows_valid_section_transfer_record(): void
    {
        $setup = $this->createTransferPrerequisites();

        $transferId = DB::table('student_section_transfers')->insertGetId([
            'student_id' => $setup['student_id'],
            'academic_year_id' => $setup['academic_year_id'],
            'from_enrollment_id' => $setup['from_enrollment_id'],
            'to_enrollment_id' => $setup['to_enrollment_id'],
            'from_class_section_id' => $setup['from_section_id'],
            'to_class_section_id' => $setup['to_section_id'],
            'transfer_date' => '2026-11-10',
            'reason' => 'إعادة توزيع الشعب لتقليل الكثافة',
            'transferred_by_user_id' => $setup['user_id'],
            'created_at' => now(),
        ]);

        $this->assertGreaterThan(0, $transferId);
        $this->assertDatabaseHas('student_section_transfers', [
            'id' => $transferId,
            'student_id' => $setup['student_id'],
            'from_enrollment_id' => $setup['from_enrollment_id'],
            'to_enrollment_id' => $setup['to_enrollment_id'],
        ]);
    }

    /**
     * Confirms that composite foreign key fk_sst_from_enrollment rejects a mismatched student_id.
     */
    public function test_composite_fk_from_enrollment_rejects_mismatched_student(): void
    {
        $setup = $this->createTransferPrerequisites();
        $otherStudentId = $this->createStudent();

        // Attempt transfer declaring otherStudentId with from_enrollment belonging to setup['student_id']
        $this->assertForeignKeyViolation(function () use ($setup, $otherStudentId) {
            DB::table('student_section_transfers')->insert([
                'student_id' => $otherStudentId,
                'academic_year_id' => $setup['academic_year_id'],
                'from_enrollment_id' => $setup['from_enrollment_id'],
                'to_enrollment_id' => $setup['to_enrollment_id'],
                'from_class_section_id' => $setup['from_section_id'],
                'to_class_section_id' => $setup['to_section_id'],
                'transfer_date' => '2026-11-10',
                'transferred_by_user_id' => $setup['user_id'],
                'created_at' => now(),
            ]);
        }, 'fk_sst_from_enrollment');
    }

    /**
     * Confirms that composite foreign key fk_sst_from_enrollment rejects a mismatched source class section.
     */
    public function test_composite_fk_from_enrollment_rejects_mismatched_section(): void
    {
        $setup = $this->createTransferPrerequisites();
        $arbitrarySectionId = $this->createClassSection($setup['academic_year_id'], $setup['grade_id']);

        // Attempt transfer claiming from_section is arbitrarySectionId when enrollment is in from_section_id
        $this->assertForeignKeyViolation(function () use ($setup, $arbitrarySectionId) {
            DB::table('student_section_transfers')->insert([
                'student_id' => $setup['student_id'],
                'academic_year_id' => $setup['academic_year_id'],
                'from_enrollment_id' => $setup['from_enrollment_id'],
                'to_enrollment_id' => $setup['to_enrollment_id'],
                'from_class_section_id' => $arbitrarySectionId,
                'to_class_section_id' => $setup['to_section_id'],
                'transfer_date' => '2026-11-10',
                'transferred_by_user_id' => $setup['user_id'],
                'created_at' => now(),
            ]);
        }, 'fk_sst_from_enrollment');
    }

    /**
     * Confirms that composite foreign key fk_sst_to_enrollment rejects a mismatched destination enrollment.
     */
    public function test_composite_fk_to_enrollment_rejects_mismatched_student(): void
    {
        $setup = $this->createTransferPrerequisites();
        $otherStudentId = $this->createStudent();

        // Destination enrollment for a different student
        $otherDestinationEnrollmentId = $this->createEnrollment(
            $otherStudentId,
            $setup['academic_year_id'],
            $setup['grade_id'],
            $setup['to_section_id'],
            ['status' => 'active']
        );

        $this->assertForeignKeyViolation(function () use ($setup, $otherDestinationEnrollmentId) {
            DB::table('student_section_transfers')->insert([
                'student_id' => $setup['student_id'],
                'academic_year_id' => $setup['academic_year_id'],
                'from_enrollment_id' => $setup['from_enrollment_id'],
                'to_enrollment_id' => $otherDestinationEnrollmentId,
                'from_class_section_id' => $setup['from_section_id'],
                'to_class_section_id' => $setup['to_section_id'],
                'transfer_date' => '2026-11-10',
                'transferred_by_user_id' => $setup['user_id'],
                'created_at' => now(),
            ]);
        }, 'fk_sst_to_enrollment');
    }

    /**
     * Confirms that composite foreign key fk_sst_to_enrollment rejects mismatched destination section.
     */
    public function test_composite_fk_to_enrollment_rejects_mismatched_section(): void
    {
        $setup = $this->createTransferPrerequisites();
        $arbitrarySectionId = $this->createClassSection($setup['academic_year_id'], $setup['grade_id']);

        $this->assertForeignKeyViolation(function () use ($setup, $arbitrarySectionId) {
            DB::table('student_section_transfers')->insert([
                'student_id' => $setup['student_id'],
                'academic_year_id' => $setup['academic_year_id'],
                'from_enrollment_id' => $setup['from_enrollment_id'],
                'to_enrollment_id' => $setup['to_enrollment_id'],
                'from_class_section_id' => $setup['from_section_id'],
                'to_class_section_id' => $arbitrarySectionId,
                'transfer_date' => '2026-11-10',
                'transferred_by_user_id' => $setup['user_id'],
                'created_at' => now(),
            ]);
        }, 'fk_sst_to_enrollment');
    }

    /**
     * Confirms that check constraint chk_sst_different_enrollments rejects identical source and destination enrollments.
     */
    public function test_check_constraint_rejects_identical_from_and_to_enrollments(): void
    {
        $setup = $this->createTransferPrerequisites();

        $this->assertCheckViolation(function () use ($setup) {
            DB::table('student_section_transfers')->insert([
                'student_id' => $setup['student_id'],
                'academic_year_id' => $setup['academic_year_id'],
                'from_enrollment_id' => $setup['from_enrollment_id'],
                'to_enrollment_id' => $setup['from_enrollment_id'],
                'from_class_section_id' => $setup['from_section_id'],
                'to_class_section_id' => $setup['to_section_id'],
                'transfer_date' => '2026-11-10',
                'transferred_by_user_id' => $setup['user_id'],
                'created_at' => now(),
            ]);
        }, 'chk_sst_different_enrollments');
    }

    /**
     * Confirms that check constraint chk_sst_different_sections rejects identical source and destination sections.
     */
    public function test_check_constraint_rejects_identical_from_and_to_sections(): void
    {
        $setup = $this->createTransferPrerequisites();

        $this->assertCheckViolation(function () use ($setup) {
            DB::table('student_section_transfers')->insert([
                'student_id' => $setup['student_id'],
                'academic_year_id' => $setup['academic_year_id'],
                'from_enrollment_id' => $setup['from_enrollment_id'],
                'to_enrollment_id' => $setup['to_enrollment_id'],
                'from_class_section_id' => $setup['from_section_id'],
                'to_class_section_id' => $setup['from_section_id'],
                'transfer_date' => '2026-11-10',
                'transferred_by_user_id' => $setup['user_id'],
                'created_at' => now(),
            ]);
        }, 'chk_sst_different_sections');
    }

    /**
     * Confirms that unique constraint uq_sst_from_enrollment prevents transferring the same source enrollment multiple times.
     */
    public function test_uniqueness_rejects_transferring_same_source_enrollment_multiple_times(): void
    {
        $setup = $this->createTransferPrerequisites();

        // 1. First transfer from from_enrollment_id -> to_enrollment_id
        DB::table('student_section_transfers')->insert([
            'student_id' => $setup['student_id'],
            'academic_year_id' => $setup['academic_year_id'],
            'from_enrollment_id' => $setup['from_enrollment_id'],
            'to_enrollment_id' => $setup['to_enrollment_id'],
            'from_class_section_id' => $setup['from_section_id'],
            'to_class_section_id' => $setup['to_section_id'],
            'transfer_date' => '2026-11-10',
            'transferred_by_user_id' => $setup['user_id'],
            'created_at' => now(),
        ]);

        // Create third section and third enrollment for attempt
        $sectionC = $this->createClassSection($setup['academic_year_id'], $setup['grade_id']);
        $enrollment3 = $this->createEnrollment(
            $setup['student_id'],
            $setup['academic_year_id'],
            $setup['grade_id'],
            $sectionC,
            ['status' => 'withdrawn']
        );

        // 2. Attempt second transfer using the same from_enrollment_id -> must violate uq_sst_from_enrollment
        $this->assertUniqueViolation(function () use ($setup, $sectionC, $enrollment3) {
            DB::table('student_section_transfers')->insert([
                'student_id' => $setup['student_id'],
                'academic_year_id' => $setup['academic_year_id'],
                'from_enrollment_id' => $setup['from_enrollment_id'],
                'to_enrollment_id' => $enrollment3,
                'from_class_section_id' => $setup['from_section_id'],
                'to_class_section_id' => $sectionC,
                'transfer_date' => '2026-11-11',
                'transferred_by_user_id' => $setup['user_id'],
                'created_at' => now(),
            ]);
        }, 'uq_sst_from_enrollment');
    }

    /**
     * Confirms that unique constraint uq_sst_to_enrollment prevents multiple transfers resulting in the same destination enrollment.
     */
    public function test_uniqueness_rejects_same_destination_enrollment_multiple_times(): void
    {
        $setup = $this->createTransferPrerequisites();

        // 1. First transfer into to_enrollment_id
        DB::table('student_section_transfers')->insert([
            'student_id' => $setup['student_id'],
            'academic_year_id' => $setup['academic_year_id'],
            'from_enrollment_id' => $setup['from_enrollment_id'],
            'to_enrollment_id' => $setup['to_enrollment_id'],
            'from_class_section_id' => $setup['from_section_id'],
            'to_class_section_id' => $setup['to_section_id'],
            'transfer_date' => '2026-11-10',
            'transferred_by_user_id' => $setup['user_id'],
            'created_at' => now(),
        ]);

        // Create third section and enrollment to act as alternate source
        $sectionC = $this->createClassSection($setup['academic_year_id'], $setup['grade_id']);
        $enrollment3 = $this->createEnrollment(
            $setup['student_id'],
            $setup['academic_year_id'],
            $setup['grade_id'],
            $sectionC,
            ['status' => 'transferred']
        );

        // 2. Attempt second transfer targeting the same to_enrollment_id -> must violate uq_sst_to_enrollment
        $this->assertUniqueViolation(function () use ($setup, $sectionC, $enrollment3) {
            DB::table('student_section_transfers')->insert([
                'student_id' => $setup['student_id'],
                'academic_year_id' => $setup['academic_year_id'],
                'from_enrollment_id' => $enrollment3,
                'to_enrollment_id' => $setup['to_enrollment_id'],
                'from_class_section_id' => $sectionC,
                'to_class_section_id' => $setup['to_section_id'],
                'transfer_date' => '2026-11-11',
                'transferred_by_user_id' => $setup['user_id'],
                'created_at' => now(),
            ]);
        }, 'uq_sst_to_enrollment');
    }

    /**
     * Confirms that row-level trigger trg_protect_sst_row_mutation blocks UPDATE operations with SQLSTATE 23000.
     */
    public function test_trigger_blocks_update_on_student_section_transfers(): void
    {
        $setup = $this->createTransferPrerequisites();

        $transferId = DB::table('student_section_transfers')->insertGetId([
            'student_id' => $setup['student_id'],
            'academic_year_id' => $setup['academic_year_id'],
            'from_enrollment_id' => $setup['from_enrollment_id'],
            'to_enrollment_id' => $setup['to_enrollment_id'],
            'from_class_section_id' => $setup['from_section_id'],
            'to_class_section_id' => $setup['to_section_id'],
            'transfer_date' => '2026-11-10',
            'reason' => 'Initial reason',
            'transferred_by_user_id' => $setup['user_id'],
            'created_at' => now(),
        ]);

        $this->assertTriggerViolation(
            function () use ($transferId) {
                DB::table('student_section_transfers')
                    ->where('id', $transferId)
                    ->update(['reason' => 'Tampered reason']);
            },
            '23000',
            'student_section_transfers is an immutable append-only audit log'
        );
    }

    /**
     * Confirms that row-level trigger trg_protect_sst_row_mutation blocks DELETE operations with SQLSTATE 23000.
     */
    public function test_trigger_blocks_delete_on_student_section_transfers(): void
    {
        $setup = $this->createTransferPrerequisites();

        $transferId = DB::table('student_section_transfers')->insertGetId([
            'student_id' => $setup['student_id'],
            'academic_year_id' => $setup['academic_year_id'],
            'from_enrollment_id' => $setup['from_enrollment_id'],
            'to_enrollment_id' => $setup['to_enrollment_id'],
            'from_class_section_id' => $setup['from_section_id'],
            'to_class_section_id' => $setup['to_section_id'],
            'transfer_date' => '2026-11-10',
            'transferred_by_user_id' => $setup['user_id'],
            'created_at' => now(),
        ]);

        $this->assertTriggerViolation(
            function () use ($transferId) {
                DB::table('student_section_transfers')
                    ->where('id', $transferId)
                    ->delete();
            },
            '23000',
            'student_section_transfers is an immutable append-only audit log'
        );
    }

    /**
     * Confirms that statement-level trigger trg_protect_sst_stmt_truncate blocks TRUNCATE operations with SQLSTATE 23000.
     */
    public function test_trigger_blocks_truncate_on_student_section_transfers(): void
    {
        $this->assertTriggerViolation(
            function () {
                DB::statement('TRUNCATE TABLE student_section_transfers');
            },
            '23000',
            'student_section_transfers is an immutable append-only audit log'
        );
    }

    /**
     * Helper to assemble a complete, valid set of prerequisite records for transfer tests.
     */
    protected function createTransferPrerequisites(): array
    {
        $studentId = $this->createStudent();
        $yearId = $this->createAcademicYear();
        $stageId = $this->createEducationalStage();
        $gradeId = $this->createGradeLevel($stageId);
        $fromSectionId = $this->createClassSection($yearId, $gradeId);
        $toSectionId = $this->createClassSection($yearId, $gradeId);
        $userId = $this->createUser();

        $fromEnrollmentId = $this->createEnrollment($studentId, $yearId, $gradeId, $fromSectionId, [
            'status' => 'transferred',
            'enrollment_date' => '2026-09-01',
            'end_date' => '2026-11-09',
        ]);

        $toEnrollmentId = $this->createEnrollment($studentId, $yearId, $gradeId, $toSectionId, [
            'status' => 'active',
            'enrollment_date' => '2026-11-10',
            'end_date' => null,
            'enrollment_type' => 'transfer_internal',
        ]);

        return [
            'student_id' => $studentId,
            'academic_year_id' => $yearId,
            'grade_id' => $gradeId,
            'from_section_id' => $fromSectionId,
            'to_section_id' => $toSectionId,
            'from_enrollment_id' => $fromEnrollmentId,
            'to_enrollment_id' => $toEnrollmentId,
            'user_id' => $userId,
        ];
    }
}
