<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Enums\Weekday;
use App\Models\User;
use App\Support\InstituteClock;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\InteractsWithInstitute;
use Tests\TestCase;

final class DashboardTest extends TestCase
{
    use DatabaseTransactions, InteractsWithInstitute;

    public function test_each_role_gets_its_own_perspective(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [$studentUser, $student] = $this->studentAccount();
        // The institute's day, which may differ from the UTC day near midnight.
        $day = InstituteClock::today();
        $today = Weekday::fromDayOfWeek($day->dayOfWeek)->value;
        $meetsToday = $this->groupOf($teacher, ['schedule_days' => [$today], 'start_date' => $day->subDay()->toDateString()]);
        $otherDay = Weekday::fromDayOfWeek(($day->dayOfWeek + 1) % 7)->value;
        $this->groupOf($teacher, ['schedule_days' => [$otherDay]]);
        $this->enroll($student, $meetsToday);

        $this->actingAs($this->admin(), 'web')->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.perspective', 'institute_admin')
            ->assertJsonStructure(['data' => ['metrics' => ['active_students', 'active_teachers', 'active_courses', 'running_groups', 'active_enrollments', 'groups_meeting_today']]]);

        $this->actingAs($teacherUser, 'web')->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.perspective', 'teacher')
            ->assertJsonPath('data.metrics.running_groups', 2)
            ->assertJsonPath('data.metrics.active_students', 1)
            ->assertJsonPath('data.metrics.groups_meeting_today.0.id', $meetsToday->id)
            ->assertJsonCount(1, 'data.metrics.groups_meeting_today');

        $this->actingAs($studentUser, 'web')->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.perspective', 'student')
            ->assertJsonPath('data.metrics.active_groups', 1)
            ->assertJsonPath('data.metrics.groups_meeting_today.0.id', $meetsToday->id);

        $this->actingAs(User::factory()->create(), 'web')->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.perspective', 'none');
    }
}
