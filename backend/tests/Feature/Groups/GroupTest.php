<?php

declare(strict_types=1);

namespace Tests\Feature\Groups;

use App\Models\Course;
use App\Models\Group;
use App\Models\Teacher;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\InteractsWithInstitute;
use Tests\TestCase;

final class GroupTest extends TestCase
{
    use DatabaseTransactions, InteractsWithInstitute;

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'course_id' => Course::factory()->create()->id,
            'teacher_id' => Teacher::factory()->create()->id,
            'name' => 'Evening group',
            'capacity' => 12,
            'start_date' => '2026-12-01',
            'end_date' => '2027-02-28',
            'schedule_days' => ['sun', 'tue'],
            'start_time' => '17:00',
            'end_time' => '18:30',
            'room_name' => 'Room 3',
        ];
    }

    public function test_the_administrator_creates_and_reads_a_group(): void
    {
        $this->actingAs($this->admin(), 'web');

        $id = $this->postJson('/api/groups', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.schedule_days', ['sun', 'tue'])
            ->assertJsonPath('data.start_time', '17:00')
            ->json('data.id');

        $this->getJson("/api/groups/{$id}")->assertOk()
            ->assertJsonPath('data.active_enrollments_count', 0)
            ->assertJsonStructure(['data' => ['course' => ['id', 'code', 'name'], 'teacher' => ['id', 'full_name']]]);
    }

    public function test_invalid_dates_times_and_days_are_rejected(): void
    {
        $this->actingAs($this->admin(), 'web');

        $this->postJson('/api/groups', $this->payload(['end_date' => '2026-11-01', 'end_time' => '16:00', 'schedule_days' => ['sun', 'sun', 'xyz']]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['end_date', 'end_time', 'schedule_days.1', 'schedule_days.2']);
    }

    public function test_an_inactive_teacher_or_course_cannot_take_a_new_group(): void
    {
        $this->actingAs($this->admin(), 'web');

        $this->postJson('/api/groups', $this->payload(['teacher_id' => Teacher::factory()->inactive()->create()->id]))
            ->assertConflict()->assertJsonPath('error_code', 'teacher_inactive');
        $this->postJson('/api/groups', $this->payload(['course_id' => Course::factory()->inactive()->create()->id]))
            ->assertConflict()->assertJsonPath('error_code', 'course_inactive');
    }

    public function test_a_partial_update_is_checked_against_the_stored_dates_and_times(): void
    {
        $group = Group::factory()->create(['start_date' => '2026-12-01', 'end_date' => '2027-01-31', 'start_time' => '10:00', 'end_time' => '12:00']);
        $this->actingAs($this->admin(), 'web');

        $this->patchJson("/api/groups/{$group->id}", ['end_date' => '2026-11-30'])->assertUnprocessable()->assertJsonValidationErrors('end_date');
        $this->patchJson("/api/groups/{$group->id}", ['start_time' => '12:00'])->assertUnprocessable()->assertJsonValidationErrors('end_time');
        $this->patchJson("/api/groups/{$group->id}", ['end_time' => '13:15', 'status' => 'planned'])->assertOk()
            ->assertJsonPath('data.end_time', '13:15')->assertJsonPath('data.status', 'planned');
    }

    public function test_capacity_cannot_drop_below_the_active_enrollments(): void
    {
        [, $teacher] = $this->teacherAccount();
        $group = $this->groupOf($teacher, ['capacity' => 3]);
        [, $first] = $this->studentAccount();
        [, $second] = $this->studentAccount();
        $this->enroll($first, $group);
        $this->enroll($second, $group);

        $this->actingAs($this->admin(), 'web')->patchJson("/api/groups/{$group->id}", ['capacity' => 1])
            ->assertConflict()->assertJsonPath('error_code', 'capacity_below_enrollments');
        $this->patchJson("/api/groups/{$group->id}", ['capacity' => 2])->assertOk();
    }

    public function test_only_a_group_without_enrollments_can_be_deleted(): void
    {
        [, $teacher] = $this->teacherAccount();
        $empty = $this->groupOf($teacher);
        $used = $this->groupOf($teacher);
        [, $student] = $this->studentAccount();
        $this->enroll($student, $used, 'withdrawn');
        $this->actingAs($this->admin(), 'web');

        $this->deleteJson("/api/groups/{$used->id}")->assertConflict()->assertJsonPath('error_code', 'resource_in_use');
        $this->deleteJson("/api/groups/{$empty->id}")->assertNoContent();
    }

    public function test_a_teacher_sees_only_their_own_groups(): void
    {
        [$user, $teacher] = $this->teacherAccount();
        [, $other] = $this->teacherAccount();
        $own = $this->groupOf($teacher);
        $foreign = $this->groupOf($other);

        $ids = array_column($this->actingAs($user, 'web')->getJson('/api/groups')->assertOk()->json('data'), 'id');
        $this->assertContains($own->id, $ids);
        $this->assertNotContains($foreign->id, $ids);

        $this->getJson("/api/groups/{$own->id}")->assertOk();
        $this->getJson("/api/groups/{$foreign->id}")->assertNotFound()->assertJsonPath('error_code', 'not_found');
        $this->patchJson("/api/groups/{$own->id}", ['name' => 'Renamed'])->assertForbidden();
        $this->postJson('/api/groups', $this->payload())->assertForbidden();
    }

    public function test_a_student_sees_groups_with_an_active_or_completed_enrollment_only(): void
    {
        [$user, $student] = $this->studentAccount();
        [, $teacher] = $this->teacherAccount();
        $active = $this->groupOf($teacher);
        $completed = $this->groupOf($teacher);
        $withdrawn = $this->groupOf($teacher);
        $unrelated = $this->groupOf($teacher);
        $this->enroll($student, $active);
        $this->enroll($student, $completed, 'completed');
        $this->enroll($student, $withdrawn, 'withdrawn');

        $ids = array_column($this->actingAs($user, 'web')->getJson('/api/groups')->assertOk()->json('data'), 'id');
        sort($ids);
        $this->assertSame([$active->id, $completed->id], $ids);

        $this->getJson("/api/groups/{$withdrawn->id}")->assertNotFound();
        $this->getJson("/api/groups/{$unrelated->id}")->assertNotFound();
    }

    public function test_malformed_and_missing_identifiers_are_not_found(): void
    {
        $this->actingAs($this->admin(), 'web');

        $this->getJson('/api/groups/abc')->assertNotFound()->assertJsonPath('error_code', 'not_found');
        $this->getJson('/api/groups/99999999999999999999')->assertNotFound();
        $this->getJson('/api/groups/999999999')->assertNotFound();
    }
}
