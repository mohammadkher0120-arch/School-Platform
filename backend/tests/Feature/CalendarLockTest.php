<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\Support\PostgresSchemaInvariantTestCase;

class CalendarLockTest extends PostgresSchemaInvariantTestCase
{
    private const LOCK = 'academic.calendar.lock';

    public function test_locking_requires_the_dedicated_permission(): void
    {
        $year = $this->createAcademicYear();
        $term = $this->createAcademicTerm($year);
        $this->putJson("/api/academic/years/$year/lock", ['is_locked' => true])->assertUnauthorized();

        $this->actingAs($this->userWith('academic.years.manage', 'academic.terms.manage'), 'web');
        $this->putJson("/api/academic/years/$year/lock", ['is_locked' => true])->assertForbidden();
        $this->putJson("/api/academic/years/$year/terms/$term/lock", ['is_locked' => true])->assertForbidden();
        $this->assertDatabaseHas('academic_years', ['id' => $year, 'is_locked' => false]);
    }

    public function test_a_year_can_be_locked_and_unlocked_and_a_lock_blocks_writes(): void
    {
        $year = $this->createAcademicYear();
        $this->actingAs($this->userWith(self::LOCK, 'academic.years.manage', 'academic.terms.manage'), 'web');
        $termPayload = ['name_ar' => 'الفصل', 'term_order' => 1, 'start_date' => '2026-09-01', 'end_date' => '2026-12-20'];

        $this->putJson("/api/academic/years/$year/lock", ['is_locked' => true])->assertOk()->assertJsonPath('data.is_locked', true);
        $this->putJson("/api/academic/years/$year/lock", ['is_locked' => true])->assertOk()->assertJsonPath('data.is_locked', true);
        $this->postJson("/api/academic/years/$year/terms", $termPayload)->assertConflict();
        $this->patchJson("/api/academic/years/$year", ['name' => 'Renamed'])->assertConflict();

        $this->putJson("/api/academic/years/$year/lock", ['is_locked' => false])->assertOk()->assertJsonPath('data.is_locked', false);
        $this->postJson("/api/academic/years/$year/terms", $termPayload)->assertCreated();
    }

    public function test_a_term_can_be_locked_but_not_unlocked_inside_a_locked_year(): void
    {
        $year = $this->createAcademicYear();
        $term = $this->createAcademicTerm($year);
        $this->actingAs($this->userWith(self::LOCK, 'academic.terms.manage'), 'web');
        $path = "/api/academic/years/$year/terms/$term";

        $this->putJson("$path/lock", ['is_locked' => true])->assertOk()->assertJsonPath('data.is_locked', true);
        $this->patchJson($path, ['name_ar' => 'محاولة'])->assertConflict();

        $this->putJson("/api/academic/years/$year/lock", ['is_locked' => true])->assertOk();
        $this->putJson("$path/lock", ['is_locked' => false])->assertConflict();
        $this->putJson("/api/academic/years/$year/lock", ['is_locked' => false])->assertOk();
        $this->putJson("$path/lock", ['is_locked' => false])->assertOk()->assertJsonPath('data.is_locked', false);
    }

    public function test_lock_requests_are_strict_and_scoped_to_existing_records(): void
    {
        $year = $this->createAcademicYear();
        $other = $this->createAcademicYear();
        $term = $this->createAcademicTerm($other);
        $this->actingAs($this->userWith(self::LOCK), 'web');

        foreach ([[], ['is_locked' => 'yes'], ['is_locked' => 1], ['is_locked' => true, 'is_current' => true]] as $body) {
            $this->putJson("/api/academic/years/$year/lock", $body)->assertUnprocessable();
        }
        $this->put("/api/academic/years/$year/lock", ['is_locked' => true])->assertStatus(415);
        $this->putJson('/api/academic/years/999999/lock', ['is_locked' => true])->assertNotFound();
        $this->putJson("/api/academic/years/$year/terms/$term/lock", ['is_locked' => true])->assertNotFound();
        $this->assertDatabaseHas('academic_years', ['id' => $year, 'is_locked' => false]);
    }

    private function userWith(string ...$permissions): User
    {
        $user = User::factory()->create();
        $role = Role::query()->forceCreate(['name' => 'lock-'.Str::uuid(), 'display_name_ar' => 'دور اختبار']);
        $user->roles()->attach($role);
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->where('name', $name)->first()
                ?? Permission::query()->forceCreate(['name' => $name, 'group' => 'academic', 'display_name_ar' => 'صلاحية اختبار']));
        }

        return $user;
    }
}
