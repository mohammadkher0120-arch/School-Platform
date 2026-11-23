<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\GrantsPermissions;
use Tests\Support\PostgresSchemaInvariantTestCase;

class StaffAndRoomsTest extends PostgresSchemaInvariantTestCase
{
    use GrantsPermissions;

    public function test_rooms_are_created_listed_filtered_and_updated(): void
    {
        $this->actingAs($this->userWithPermissions('academic.rooms.view', 'academic.rooms.manage'), 'web');

        $created = $this->postJson('/api/academic/rooms', ['code' => ' R-101 ', 'name_ar' => 'غرفة 101', 'room_type' => 'laboratory', 'capacity' => 24])
            ->assertCreated()->assertJsonPath('data.code', 'R-101')->assertJsonPath('data.room_type', 'laboratory')->assertJsonPath('data.is_active', true);
        $id = $created->json('data.id');
        $this->postJson('/api/academic/rooms', ['code' => 'R-102', 'name_ar' => 'قاعة', 'name_en' => 'Hall'])->assertCreated()->assertJsonPath('data.room_type', 'classroom');

        $this->patchJson("/api/academic/rooms/$id", ['name_en' => 'Lab 101', 'capacity' => null])->assertOk()
            ->assertJsonPath('data.name_en', 'Lab 101')->assertJsonPath('data.capacity', null);
        $this->getJson('/api/academic/rooms?room_type=laboratory')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/academic/rooms?q=hall')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'R-102');
        $this->getJson("/api/academic/rooms/$id")->assertOk()->assertJsonPath('data.name_en', 'Lab 101');

        // The code is permanent and unique.
        $this->patchJson("/api/academic/rooms/$id", ['code' => 'X'])->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->postJson('/api/academic/rooms', ['code' => 'R-101', 'name_ar' => 'مكرر'])->assertConflict()
            ->assertExactJson(['message' => 'A room with that code already exists.']);
        foreach ([['code' => '', 'name_ar' => 'x'], ['code' => 'A', 'name_ar' => 'x', 'room_type' => 'castle'], ['code' => 'A', 'name_ar' => 'x', 'capacity' => 0], ['code' => 'A', 'name_ar' => 'x', 'is_active' => true]] as $body) {
            $this->postJson('/api/academic/rooms', $body)->assertUnprocessable();
        }
        $this->getJson('/api/academic/rooms/9999999')->assertNotFound();
    }

    public function test_a_room_in_use_by_an_active_section_cannot_be_deactivated(): void
    {
        $room = DB::table('rooms')->insertGetId(['code' => 'R-1', 'name_ar' => 'غرفة']);
        $year = $this->createAcademicYear();
        $section = $this->createClassSection($year, $this->createGradeLevel($this->createEducationalStage()), ['room_id' => $room]);
        $this->actingAs($this->userWithPermissions('academic.rooms.manage'), 'web');

        $this->patchJson("/api/academic/rooms/$room", ['is_active' => false])->assertConflict()
            ->assertExactJson(['message' => 'The room is assigned to active class sections.']);
        DB::table('class_sections')->where('id', $section)->update(['is_active' => false]);
        $this->patchJson("/api/academic/rooms/$room", ['is_active' => false])->assertOk();
    }

    public function test_sections_can_be_placed_in_active_rooms_only(): void
    {
        $year = $this->createAcademicYear();
        $grade = $this->createGradeLevel($this->createEducationalStage(['code' => 'primary']));
        $room = DB::table('rooms')->insertGetId(['code' => 'R-1', 'name_ar' => 'غرفة']);
        $closed = DB::table('rooms')->insertGetId(['code' => 'R-2', 'name_ar' => 'مغلقة', 'is_active' => false]);
        $this->actingAs($this->userWithPermissions('academic.sections.manage'), 'web');
        $path = "/api/academic/years/$year/sections";
        $payload = ['grade_level_id' => $grade, 'section_code' => 'A', 'name_ar' => 'شعبة'];

        $this->postJson($path, [...$payload, 'room_id' => $closed])->assertConflict()->assertExactJson(['message' => 'The room is inactive or does not exist.']);
        $this->postJson($path, [...$payload, 'room_id' => 9999999])->assertConflict();
        $section = $this->postJson($path, [...$payload, 'room_id' => $room])->assertCreated()->assertJsonPath('data.room_id', $room)->json('data.id');
        $this->patchJson("$path/$section", ['room_id' => $closed])->assertConflict();
        $this->patchJson("$path/$section", ['room_id' => null])->assertOk()->assertJsonPath('data.room_id', null);
    }

    public function test_departments_and_positions_keep_their_references_consistent(): void
    {
        $this->actingAs($this->userWithPermissions('academic.staff.view', 'academic.staff.manage'), 'web');
        $department = $this->postJson('/api/academic/departments', ['code' => 'ADM', 'name_ar' => 'الإدارة'])->assertCreated()->json('data.id');
        $this->postJson('/api/academic/departments', ['code' => 'ADM', 'name_ar' => 'مكرر'])->assertConflict()
            ->assertExactJson(['message' => 'A department with that code already exists.']);

        $this->postJson('/api/academic/staff-positions', ['code' => 'CLK', 'name_ar' => 'كاتب', 'department_id' => 999999])->assertConflict();
        $position = $this->postJson('/api/academic/staff-positions', ['code' => 'CLK', 'name_ar' => 'كاتب', 'department_id' => (int) $department])
            ->assertCreated()->assertJsonPath('data.department_id', $department)->json('data.id');
        $this->postJson('/api/academic/staff-positions', ['code' => 'CLK', 'name_ar' => 'مكرر'])->assertConflict()
            ->assertExactJson(['message' => 'A staff position with that code already exists.']);
        $this->getJson('/api/academic/staff-positions?department_id='.$department)->assertOk()->assertJsonCount(1, 'data');

        $staff = $this->postJson('/api/academic/staff', ['employee_number' => 'S-1', 'name_ar' => 'موظف', 'department_id' => (int) $department, 'position_id' => (int) $position])
            ->assertCreated()->json('data.id');
        $this->patchJson("/api/academic/staff-positions/$position", ['is_active' => false])->assertConflict()
            ->assertExactJson(['message' => 'The position is held by active staff members.']);
        $this->patchJson("/api/academic/departments/$department", ['is_active' => false])->assertConflict()
            ->assertExactJson(['message' => 'The department still has active positions or staff members.']);

        $this->patchJson("/api/academic/staff/$staff", ['is_active' => false])->assertOk();
        $this->patchJson("/api/academic/staff-positions/$position", ['is_active' => false])->assertOk();
        $this->patchJson("/api/academic/departments/$department", ['is_active' => false])->assertOk();
        $this->getJson('/api/academic/departments?is_active=false')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_staff_members_are_managed_with_unique_identifiers_and_account_links(): void
    {
        $this->actingAs($this->userWithPermissions('academic.staff.view', 'academic.staff.manage'), 'web');
        $payload = ['employee_number' => 'S-1', 'name_ar' => ' موظف ', 'national_id' => 'N-1', 'gender' => 'female', 'birth_date' => '1990-05-01',
            'email' => 'staff@example.test', 'phone' => '0790000000', 'hire_date' => '2020-09-01'];

        $id = $this->postJson('/api/academic/staff', $payload)->assertCreated()->assertJsonPath('data.name_ar', 'موظف')
            ->assertJsonPath('data.birth_date', '1990-05-01')->assertJsonPath('data.user_id', null)->json('data.id');
        $this->postJson('/api/academic/staff', [...$payload, 'national_id' => 'N-2'])->assertConflict()
            ->assertExactJson(['message' => 'A staff member with that employee number already exists.']);
        $this->postJson('/api/academic/staff', [...$payload, 'employee_number' => 'S-2'])->assertConflict()
            ->assertExactJson(['message' => 'A staff member with that identification already exists.']);
        foreach ([['gender' => 'x'], ['email' => 'nope'], ['birth_date' => '1990-02-30'], ['hire_date' => '2020-9-1']] as $bad) {
            $this->postJson('/api/academic/staff', [...$payload, 'employee_number' => 'S-9', 'national_id' => 'N-9', ...$bad])->assertUnprocessable();
        }
        $this->patchJson("/api/academic/staff/$id", ['employee_number' => 'S-5'])->assertUnprocessable();

        $account = $this->createUser();
        $this->putJson("/api/academic/staff/$id/user", ['user_id' => (string) $account])->assertOk()->assertJsonPath('data.user_id', (string) $account);
        $other = $this->postJson('/api/academic/staff', ['employee_number' => 'S-3', 'name_ar' => 'آخر'])->json('data.id');
        $this->putJson("/api/academic/staff/$other/user", ['user_id' => (string) $account])->assertConflict()
            ->assertExactJson(['message' => 'That user account is already linked to a staff member.']);
        $this->deleteJson("/api/academic/staff/$id/user")->assertOk()->assertJsonPath('data.user_id', null);

        $this->getJson('/api/academic/staff?q=S-3')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/academic/staff?is_active=true')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_a_position_must_belong_to_the_chosen_department(): void
    {
        $this->actingAs($this->userWithPermissions('academic.staff.manage'), 'web');
        $one = DB::table('departments')->insertGetId(['code' => 'D1', 'name_ar' => 'قسم']);
        $two = DB::table('departments')->insertGetId(['code' => 'D2', 'name_ar' => 'قسم 2']);
        $position = DB::table('staff_positions')->insertGetId(['code' => 'P1', 'name_ar' => 'منصب', 'department_id' => $one]);

        $this->postJson('/api/academic/staff', ['employee_number' => 'S-1', 'name_ar' => 'موظف', 'department_id' => $two, 'position_id' => $position])
            ->assertConflict()->assertExactJson(['message' => 'The position belongs to a different department.']);
        $this->assertDatabaseCount('staff_members', 0);
    }

    public function test_the_new_resources_require_their_permissions(): void
    {
        $this->actingAs($this->userWithPermissions('academic.rooms.view', 'academic.staff.view'), 'web');

        $this->getJson('/api/academic/rooms')->assertOk();
        $this->getJson('/api/academic/staff')->assertOk();
        $this->postJson('/api/academic/rooms', ['code' => 'R', 'name_ar' => 'غرفة'])->assertForbidden();
        $this->postJson('/api/academic/staff', ['employee_number' => 'S', 'name_ar' => 'موظف'])->assertForbidden();
        $this->postJson('/api/academic/departments', ['code' => 'D', 'name_ar' => 'قسم'])->assertForbidden();
        $this->putJson('/api/academic/staff/1/user', ['user_id' => '1'])->assertForbidden();

        $this->actingAs($this->userWithPermissions('academic.sections.view'), 'web');
        $this->getJson('/api/academic/rooms')->assertForbidden();
        $this->getJson('/api/academic/departments')->assertForbidden();
    }
}
