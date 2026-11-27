<?php

declare(strict_types=1);

namespace Tests\Feature\Timetable;

use App\Models\Exam;
use App\Models\HomeworkAssignment;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\InteractsWithInstitute;
use Tests\TestCase;

final class TimetableTest extends TestCase
{
    use DatabaseTransactions, InteractsWithInstitute;

    public function test_a_week_shows_each_role_its_own_meetings_exams_and_deadlines(): void
    {
        config(['institute.timezone' => 'Asia/Amman']);
        // Sunday 6 December 2026, 10:00 in Amman.
        $this->travelTo(CarbonImmutable::parse('2026-12-06 07:00:00', 'UTC'));
        [$teacherUser, $teacher] = $this->teacherAccount();
        [$otherUser, $other] = $this->teacherAccount();
        [$studentUser, $student] = $this->studentAccount();
        [$formerUser, $former] = $this->studentAccount();
        $group = $this->groupOf($teacher, ['schedule_days' => ['sun', 'tue'], 'start_time' => '17:00', 'end_time' => '19:00', 'start_date' => '2026-11-01', 'end_date' => '2026-12-08', 'status' => 'active']);
        $this->groupOf($other, ['schedule_days' => ['mon'], 'status' => 'active']);
        $this->enroll($student, $group);
        $this->enroll($former, $group, 'completed');
        Exam::factory()->online()->create(['group_id' => $group->id, 'title' => 'Online', 'opens_at' => '2026-12-07 15:00:00+00', 'closes_at' => '2026-12-07 18:00:00+00']);
        Exam::factory()->create(['group_id' => $group->id, 'title' => 'Paper', 'exam_date' => '2026-12-10']);
        Exam::factory()->create(['group_id' => $group->id, 'title' => 'Later', 'exam_date' => '2026-12-15']);
        HomeworkAssignment::factory()->create(['group_id' => $group->id, 'title' => 'Due', 'due_at' => '2026-12-08 20:59:00+00']);

        $week = $this->actingAs($studentUser, 'web')->getJson('/api/timetable')->assertOk()->json('data');
        $this->assertSame('2026-12-06', $week['from']);
        $this->assertSame('2026-12-12', $week['to']);
        $this->assertTrue($week['days'][0]['is_today']);
        $this->assertSame('sun', $week['days'][0]['weekday']);
        // Sunday 6 and Tuesday 8; the group ends on the 8th, so no meeting after it.
        $this->assertSame(['2026-12-06', '2026-12-08'], array_column($week['meetings'], 'date'));
        $this->assertSame('17:00', $week['meetings'][0]['start_time']);
        $this->assertSame(['Online', 'Paper'], array_column($week['exams'], 'title'));
        $this->assertSame('2026-12-07', $week['exams'][0]['date']);
        $this->assertSame('2026-12-08', $week['homework'][0]['date'], 'A deadline at 23:59 in Amman stays on its day.');

        $this->getJson('/api/timetable?from=2026-12-13')->assertOk()->assertJsonCount(0, 'data.meetings')->assertJsonPath('data.exams.0.title', 'Later');
        $this->getJson('/api/timetable?from=2026-02-30')->assertUnprocessable();

        $this->actingAs($formerUser, 'web')->getJson('/api/timetable')->assertOk()->assertJsonCount(0, 'data.meetings');
        $this->actingAs($teacherUser, 'web')->getJson('/api/timetable')->assertOk()->assertJsonCount(2, 'data.meetings');
        $this->actingAs($otherUser, 'web')->getJson('/api/timetable')->assertOk()->assertJsonPath('data.meetings.0.date', '2026-12-07')->assertJsonCount(0, 'data.exams');
        $this->actingAs($this->admin(), 'web')->getJson('/api/timetable')->assertOk()->assertJsonCount(3, 'data.meetings');
    }
}
