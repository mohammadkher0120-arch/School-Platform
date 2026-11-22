<?php

namespace Tests\Feature\Schema;

use Illuminate\Support\Facades\DB;
use Tests\Support\PostgresSchemaInvariantTestCase;

class GuardianStudentConstraintTest extends PostgresSchemaInvariantTestCase
{
    /**
     * Confirms that the partial unique index permits only ONE active primary contact per student.
     */
    public function test_allows_only_one_active_primary_contact_per_student(): void
    {
        $studentId = $this->createStudent();
        $guardianId1 = $this->createGuardian();
        $guardianId2 = $this->createGuardian();

        // 1. Assign first active primary contact
        DB::table('guardian_student')->insert([
            'guardian_id' => $guardianId1,
            'student_id' => $studentId,
            'relationship_type' => 'father',
            'is_primary_contact' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 2. Attempt to assign second active primary contact for the same student -> must violate idx_guardian_student_single_active_primary
        $this->assertUniqueViolation(function () use ($studentId, $guardianId2) {
            DB::table('guardian_student')->insert([
                'guardian_id' => $guardianId2,
                'student_id' => $studentId,
                'relationship_type' => 'mother',
                'is_primary_contact' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 'idx_guardian_student_single_active_primary');
    }

    /**
     * Confirms that an inactive historical primary contact does NOT block assigning a new active primary contact.
     */
    public function test_inactive_primary_contact_does_not_block_new_active_primary_contact(): void
    {
        $studentId = $this->createStudent();
        $guardianId1 = $this->createGuardian();
        $guardianId2 = $this->createGuardian();

        // 1. Inactive historical primary contact (is_active = false)
        DB::table('guardian_student')->insert([
            'guardian_id' => $guardianId1,
            'student_id' => $studentId,
            'relationship_type' => 'father',
            'is_primary_contact' => true,
            'is_active' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 2. New active primary contact (is_active = true) -> must succeed
        $linkId2 = DB::table('guardian_student')->insertGetId([
            'guardian_id' => $guardianId2,
            'student_id' => $studentId,
            'relationship_type' => 'mother',
            'is_primary_contact' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertGreaterThan(0, $linkId2);
        $this->assertDatabaseHas('guardian_student', ['guardian_id' => $guardianId1, 'is_active' => false]);
        $this->assertDatabaseHas('guardian_student', ['guardian_id' => $guardianId2, 'is_active' => true]);
    }

    /**
     * Confirms that multiple active NON-primary contacts can coexist alongside an active primary contact.
     */
    public function test_multiple_active_non_primary_contacts_allowed(): void
    {
        $studentId = $this->createStudent();
        $guardianId1 = $this->createGuardian();
        $guardianId2 = $this->createGuardian();
        $guardianId3 = $this->createGuardian();

        // Primary contact
        DB::table('guardian_student')->insert([
            'guardian_id' => $guardianId1,
            'student_id' => $studentId,
            'relationship_type' => 'father',
            'is_primary_contact' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Secondary contact 1
        DB::table('guardian_student')->insert([
            'guardian_id' => $guardianId2,
            'student_id' => $studentId,
            'relationship_type' => 'mother',
            'is_primary_contact' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Secondary contact 2
        DB::table('guardian_student')->insert([
            'guardian_id' => $guardianId3,
            'student_id' => $studentId,
            'relationship_type' => 'uncle',
            'is_primary_contact' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $count = DB::table('guardian_student')
            ->where('student_id', $studentId)
            ->where('is_active', true)
            ->count();

        $this->assertSame(3, $count);
    }

    /**
     * Confirms that the composite unique constraint uq_guardian_student_pair rejects duplicate pairings.
     */
    public function test_rejects_duplicate_guardian_student_pairing(): void
    {
        $studentId = $this->createStudent();
        $guardianId = $this->createGuardian();

        DB::table('guardian_student')->insert([
            'guardian_id' => $guardianId,
            'student_id' => $studentId,
            'relationship_type' => 'father',
            'is_primary_contact' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertUniqueViolation(function () use ($studentId, $guardianId) {
            DB::table('guardian_student')->insert([
                'guardian_id' => $guardianId,
                'student_id' => $studentId,
                'relationship_type' => 'legal_guardian',
                'is_primary_contact' => false,
                'is_active' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 'uq_guardian_student_pair');
    }
}
