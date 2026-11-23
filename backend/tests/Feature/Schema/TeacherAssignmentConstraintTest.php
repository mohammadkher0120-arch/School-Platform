<?php

namespace Tests\Feature\Schema;

use Illuminate\Support\Facades\DB;
use Tests\Support\PostgresSchemaInvariantTestCase;

class TeacherAssignmentConstraintTest extends PostgresSchemaInvariantTestCase
{
    /**
     * Confirms that PostgreSQL UNIQUE NULLS NOT DISTINCT rejects exact duplicate assignments
     * even when academic_term_id is NULL (representing full-year assignments).
     */
    public function test_nulls_not_distinct_rejects_duplicate_assignment_with_null_term(): void
    {
        $yearId = $this->createAcademicYear();
        $stageId = $this->createEducationalStage();
        $gradeId = $this->createGradeLevel($stageId);
        $sectionId = $this->createClassSection($yearId, $gradeId);
        $subjectId = $this->createSubject();
        $this->createCurriculumSubject($yearId, $gradeId, $subjectId);
        $teacherId = $this->createTeacher();

        // 1. First annual assignment with academic_term_id = NULL
        DB::table('teacher_class_assignments')->insert([
            'academic_year_id' => $yearId,
            'grade_level_id' => $gradeId,
            'class_section_id' => $sectionId,
            'subject_id' => $subjectId,
            'teacher_id' => $teacherId,
            'academic_term_id' => null,
            'role_in_class' => 'lead',
            'start_date' => '2026-09-01',
            'end_date' => null,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 2. Second identical assignment with academic_term_id = NULL -> must violate uq_tca_prevent_exact_duplicate
        $this->assertUniqueViolation(function () use ($yearId, $gradeId, $sectionId, $subjectId, $teacherId) {
            DB::table('teacher_class_assignments')->insert([
                'academic_year_id' => $yearId,
                'grade_level_id' => $gradeId,
                'class_section_id' => $sectionId,
                'subject_id' => $subjectId,
                'teacher_id' => $teacherId,
                'academic_term_id' => null,
                'role_in_class' => 'lead',
                'start_date' => '2026-09-01',
                'end_date' => null,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 'uq_tca_prevent_exact_duplicate');
    }

    /**
     * Confirms that UNIQUE NULLS NOT DISTINCT also rejects duplicate term-specific assignments.
     */
    public function test_nulls_not_distinct_rejects_duplicate_term_specific_assignment(): void
    {
        $yearId = $this->createAcademicYear();
        $termId = $this->createAcademicTerm($yearId);
        $stageId = $this->createEducationalStage();
        $gradeId = $this->createGradeLevel($stageId);
        $sectionId = $this->createClassSection($yearId, $gradeId);
        $subjectId = $this->createSubject();
        $this->createCurriculumSubject($yearId, $gradeId, $subjectId);
        $teacherId = $this->createTeacher();

        DB::table('teacher_class_assignments')->insert([
            'academic_year_id' => $yearId,
            'grade_level_id' => $gradeId,
            'class_section_id' => $sectionId,
            'subject_id' => $subjectId,
            'teacher_id' => $teacherId,
            'academic_term_id' => $termId,
            'role_in_class' => 'lead',
            'start_date' => '2026-09-01',
            'end_date' => null,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertUniqueViolation(function () use ($yearId, $gradeId, $sectionId, $subjectId, $teacherId, $termId) {
            DB::table('teacher_class_assignments')->insert([
                'academic_year_id' => $yearId,
                'grade_level_id' => $gradeId,
                'class_section_id' => $sectionId,
                'subject_id' => $subjectId,
                'teacher_id' => $teacherId,
                'academic_term_id' => $termId,
                'role_in_class' => 'lead',
                'start_date' => '2026-09-01',
                'end_date' => null,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 'uq_tca_prevent_exact_duplicate');
    }

    /**
     * Confirms that differing roles or start dates are safely permitted for the same teacher and class.
     */
    public function test_allows_different_roles_or_dates_for_same_teacher_and_subject(): void
    {
        $yearId = $this->createAcademicYear();
        $stageId = $this->createEducationalStage();
        $gradeId = $this->createGradeLevel($stageId);
        $sectionId = $this->createClassSection($yearId, $gradeId);
        $subjectId = $this->createSubject();
        $this->createCurriculumSubject($yearId, $gradeId, $subjectId);
        $teacherId = $this->createTeacher();

        // Lead assignment
        $id1 = DB::table('teacher_class_assignments')->insertGetId([
            'academic_year_id' => $yearId,
            'grade_level_id' => $gradeId,
            'class_section_id' => $sectionId,
            'subject_id' => $subjectId,
            'teacher_id' => $teacherId,
            'academic_term_id' => null,
            'role_in_class' => 'lead',
            'start_date' => '2026-09-01',
            'end_date' => '2026-11-01',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Co-teacher assignment at same start date
        $id2 = DB::table('teacher_class_assignments')->insertGetId([
            'academic_year_id' => $yearId,
            'grade_level_id' => $gradeId,
            'class_section_id' => $sectionId,
            'subject_id' => $subjectId,
            'teacher_id' => $teacherId,
            'academic_term_id' => null,
            'role_in_class' => 'co_teacher',
            'start_date' => '2026-09-01',
            'end_date' => null,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Lead assignment at subsequent start date
        $id3 = DB::table('teacher_class_assignments')->insertGetId([
            'academic_year_id' => $yearId,
            'grade_level_id' => $gradeId,
            'class_section_id' => $sectionId,
            'subject_id' => $subjectId,
            'teacher_id' => $teacherId,
            'academic_term_id' => null,
            'role_in_class' => 'lead',
            'start_date' => '2026-11-02',
            'end_date' => null,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertGreaterThan(0, $id1);
        $this->assertGreaterThan(0, $id2);
        $this->assertGreaterThan(0, $id3);
    }

    /**
     * Confirms that composite foreign key fk_tca_curriculum rejects assigning a subject
     * that has not been configured in curriculum_subjects for the given academic year and grade level.
     */
    public function test_composite_foreign_key_curriculum_rejects_subject_not_in_curriculum(): void
    {
        $yearId = $this->createAcademicYear();
        $stageId = $this->createEducationalStage();
        $gradeId = $this->createGradeLevel($stageId);
        $sectionId = $this->createClassSection($yearId, $gradeId);
        $teacherId = $this->createTeacher();

        // Subject exists in catalog, but NOT associated with ($yearId, $gradeId) in curriculum_subjects
        $unassociatedSubjectId = $this->createSubject();

        $this->assertForeignKeyViolation(function () use ($yearId, $gradeId, $sectionId, $unassociatedSubjectId, $teacherId) {
            DB::table('teacher_class_assignments')->insert([
                'academic_year_id' => $yearId,
                'grade_level_id' => $gradeId,
                'class_section_id' => $sectionId,
                'subject_id' => $unassociatedSubjectId,
                'teacher_id' => $teacherId,
                'academic_term_id' => null,
                'role_in_class' => 'lead',
                'start_date' => '2026-09-01',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 'fk_tca_curriculum');
    }

    /**
     * Confirms that composite foreign key fk_tca_section_year_grade rejects mismatched section relationships.
     */
    public function test_composite_foreign_key_section_rejects_mismatched_year(): void
    {
        $yearId = $this->createAcademicYear();
        $otherYearId = $this->createAcademicYear();
        $stageId = $this->createEducationalStage();
        $gradeId = $this->createGradeLevel($stageId);
        $sectionId = $this->createClassSection($yearId, $gradeId);
        $subjectId = $this->createSubject();
        $this->createCurriculumSubject($otherYearId, $gradeId, $subjectId);
        $teacherId = $this->createTeacher();

        // Attempt assignment where section is in yearId, but assignment claims otherYearId
        $this->assertForeignKeyViolation(function () use ($otherYearId, $gradeId, $sectionId, $subjectId, $teacherId) {
            DB::table('teacher_class_assignments')->insert([
                'academic_year_id' => $otherYearId,
                'grade_level_id' => $gradeId,
                'class_section_id' => $sectionId,
                'subject_id' => $subjectId,
                'teacher_id' => $teacherId,
                'academic_term_id' => null,
                'role_in_class' => 'lead',
                'start_date' => (string) DB::table('academic_years')->where('id', $otherYearId)->value('start_date'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 'fk_tca_section_year_grade');
    }

    /**
     * Confirms that composite foreign key fk_tca_term_year rejects a term belonging to a different academic year.
     */
    public function test_composite_foreign_key_term_rejects_term_from_different_academic_year(): void
    {
        $yearId1 = $this->createAcademicYear();
        $yearId2 = $this->createAcademicYear();
        $termIdInYear2 = $this->createAcademicTerm($yearId2);

        $stageId = $this->createEducationalStage();
        $gradeId = $this->createGradeLevel($stageId);
        $sectionId = $this->createClassSection($yearId1, $gradeId);
        $subjectId = $this->createSubject();
        $this->createCurriculumSubject($yearId1, $gradeId, $subjectId);
        $teacherId = $this->createTeacher();

        // Attempt assignment in yearId1 referencing termIdInYear2
        $this->assertForeignKeyViolation(function () use ($yearId1, $gradeId, $sectionId, $subjectId, $teacherId, $termIdInYear2) {
            DB::table('teacher_class_assignments')->insert([
                'academic_year_id' => $yearId1,
                'grade_level_id' => $gradeId,
                'class_section_id' => $sectionId,
                'subject_id' => $subjectId,
                'teacher_id' => $teacherId,
                'academic_term_id' => $termIdInYear2,
                'role_in_class' => 'lead',
                'start_date' => '2026-09-01',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 'fk_tca_term_year');
    }

    /**
     * Confirms that check constraint chk_tca_dates rejects end_date preceding start_date.
     */
    public function test_date_check_constraint_rejects_end_date_before_start_date(): void
    {
        $yearId = $this->createAcademicYear();
        $stageId = $this->createEducationalStage();
        $gradeId = $this->createGradeLevel($stageId);
        $sectionId = $this->createClassSection($yearId, $gradeId);
        $subjectId = $this->createSubject();
        $this->createCurriculumSubject($yearId, $gradeId, $subjectId);
        $teacherId = $this->createTeacher();

        $this->assertCheckViolation(function () use ($yearId, $gradeId, $sectionId, $subjectId, $teacherId) {
            DB::table('teacher_class_assignments')->insert([
                'academic_year_id' => $yearId,
                'grade_level_id' => $gradeId,
                'class_section_id' => $sectionId,
                'subject_id' => $subjectId,
                'teacher_id' => $teacherId,
                'academic_term_id' => null,
                'role_in_class' => 'lead',
                'start_date' => '2026-09-01',
                'end_date' => '2026-08-31',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 'chk_tca_dates');
    }

    /**
     * Confirms that check constraint chk_tca_role rejects unapproved role values.
     */
    public function test_role_check_constraint_rejects_invalid_role(): void
    {
        $yearId = $this->createAcademicYear();
        $stageId = $this->createEducationalStage();
        $gradeId = $this->createGradeLevel($stageId);
        $sectionId = $this->createClassSection($yearId, $gradeId);
        $subjectId = $this->createSubject();
        $this->createCurriculumSubject($yearId, $gradeId, $subjectId);
        $teacherId = $this->createTeacher();

        $this->assertCheckViolation(function () use ($yearId, $gradeId, $sectionId, $subjectId, $teacherId) {
            DB::table('teacher_class_assignments')->insert([
                'academic_year_id' => $yearId,
                'grade_level_id' => $gradeId,
                'class_section_id' => $sectionId,
                'subject_id' => $subjectId,
                'teacher_id' => $teacherId,
                'academic_term_id' => null,
                'role_in_class' => 'unsupported_role',
                'start_date' => '2026-09-01',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 'chk_tca_role');
    }
}
