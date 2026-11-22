<?php

namespace Tests\Feature\Schema;

use Illuminate\Support\Facades\DB;
use Tests\Support\PostgresSchemaInvariantTestCase;

class SchoolProfileConstraintTest extends PostgresSchemaInvariantTestCase
{
    /**
     * Confirms that a school profile record with id = 1 can be successfully inserted.
     */
    public function test_allows_inserting_school_profile_with_id_1(): void
    {
        $id = DB::table('school_profile')->insertGetId([
            'id' => 1,
            'name' => 'المدرسة النموذجية التجريبية',
            'code' => 'SCH-001',
            'timezone' => 'UTC',
            'locale' => 'ar',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame(1, (int) $id);
        $this->assertDatabaseHas('school_profile', ['id' => 1, 'code' => 'SCH-001']);
    }

    /**
     * Confirms that the database-level CHECK constraint rejects any school profile ID other than 1.
     */
    public function test_singleton_check_constraint_rejects_id_other_than_1(): void
    {
        // Test with ID = 2
        $this->assertCheckViolation(function () {
            DB::table('school_profile')->insert([
                'id' => 2,
                'name' => 'مدرسة غير مصرح بها',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 'chk_school_profile_singleton');

        // Test with ID = 0
        $this->assertCheckViolation(function () {
            DB::table('school_profile')->insert([
                'id' => 0,
                'name' => 'مدرسة بصفر',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 'chk_school_profile_singleton');
    }

    /**
     * Confirms that inserting a second record with id = 1 is rejected by the PRIMARY KEY.
     */
    public function test_rejects_second_record_with_id_1_due_to_primary_key(): void
    {
        DB::table('school_profile')->insert([
            'id' => 1,
            'name' => 'المدرسة الأولى',
            'code' => 'FIRST',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertUniqueViolation(function () {
            DB::table('school_profile')->insert([
                'id' => 1,
                'name' => 'المدرسة المكررة',
                'code' => 'SECOND',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 'school_profile_pkey');
    }
}
