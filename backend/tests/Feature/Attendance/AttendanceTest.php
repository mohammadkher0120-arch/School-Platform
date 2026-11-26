<?php

declare(strict_types=1);

namespace Tests\Feature\Attendance;

use App\Models\AttendanceRecord;
use App\Models\GroupSession;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\InteractsWithInstitute;
use Tests\TestCase;

final class AttendanceTest extends TestCase
{
    use DatabaseTransactions, InteractsWithInstitute;

    public function test_taking_attendance_then_correcting_it_with_a_reason(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [, $alice] = $this->studentAccount();
        [, $bob] = $this->studentAccount();
        $group = $this->groupOf($teacher, ['start_date' => now()->subMonth()->toDateString()]);
        $this->enroll($alice, $group);
        $this->enroll($bob, $group);
        $this->actingAs($teacherUser, 'web');

        $session = $this->postJson("/api/groups/{$group->id}/sessions", ['session_date' => now()->toDateString(), 'topic' => 'Introduction'])
            ->assertCreated()->json('data.id');
        $this->postJson("/api/groups/{$group->id}/sessions", ['session_date' => now()->toDateString()])
            ->assertConflict()->assertJsonPath('error_code', 'session_exists');

        $roster = $this->postJson("/api/sessions/{$session}/attendance", ['records' => [
            ['student_id' => $alice->id, 'status' => 'present'],
            ['student_id' => $bob->id, 'status' => 'absent', 'note' => 'No notice'],
        ]])->assertOk()->json('data.roster');
        $this->assertCount(2, $roster);

        // Re-sending the same status is fine; a different status needs a correction.
        $this->postJson("/api/sessions/{$session}/attendance", ['records' => [['student_id' => $alice->id, 'status' => 'present', 'note' => 'On time']]])->assertOk();
        $this->postJson("/api/sessions/{$session}/attendance", ['records' => [['student_id' => $bob->id, 'status' => 'excused']]])
            ->assertConflict()->assertJsonPath('error_code', 'correction_required');

        $record = AttendanceRecord::query()->where('student_id', $bob->id)->firstOrFail();
        $this->patchJson("/api/attendance/{$record->id}", ['status' => 'excused'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->patchJson("/api/attendance/{$record->id}", ['status' => 'excused', 'reason' => 'Medical note received'])->assertOk()->assertJsonPath('data.status', 'excused');
        $this->patchJson("/api/attendance/{$record->id}", ['status' => 'excused', 'reason' => 'Again'])->assertConflict()->assertJsonPath('error_code', 'correction_unchanged');
        $this->getJson("/api/attendance/{$record->id}/corrections")->assertOk()
            ->assertJsonPath('data.0.old_value', 'absent')->assertJsonPath('data.0.new_value', 'excused')
            ->assertJsonPath('data.0.corrected_by.id', $teacherUser->id);
    }

    public function test_sessions_must_fall_in_the_group_dates_and_students_must_be_enrolled(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [, $outsider] = $this->studentAccount();
        $group = $this->groupOf($teacher, ['start_date' => '2026-01-01', 'end_date' => '2026-03-31']);
        $session = GroupSession::factory()->create(['group_id' => $group->id, 'session_date' => '2026-02-01']);
        $this->actingAs($teacherUser, 'web');

        $this->postJson("/api/groups/{$group->id}/sessions", ['session_date' => '2026-05-01'])->assertConflict()->assertJsonPath('error_code', 'session_outside_group_dates');
        $this->postJson("/api/sessions/{$session->id}/attendance", ['records' => [['student_id' => $outsider->id, 'status' => 'present']]])
            ->assertConflict()->assertJsonPath('error_code', 'student_not_enrolled');
        $this->postJson("/api/sessions/{$session->id}/attendance", ['records' => [['student_id' => 1, 'status' => 'sleeping']]])
            ->assertUnprocessable()->assertJsonValidationErrors('records.0.status');
    }

    public function test_students_see_only_their_own_attendance(): void
    {
        [, $teacher] = $this->teacherAccount();
        [$aliceUser, $alice] = $this->studentAccount();
        [, $bob] = $this->studentAccount();
        $group = $this->groupOf($teacher);
        $this->enroll($alice, $group);
        $this->enroll($bob, $group);
        $session = GroupSession::factory()->create(['group_id' => $group->id]);
        $aliceRecord = AttendanceRecord::query()->create(['session_id' => $session->id, 'student_id' => $alice->id, 'status' => 'late']);
        $bobRecord = AttendanceRecord::query()->create(['session_id' => $session->id, 'student_id' => $bob->id, 'status' => 'absent']);
        $this->actingAs($aliceUser, 'web');

        $this->getJson("/api/groups/{$group->id}/sessions")->assertOk()->assertJsonPath('data.0.my_record.status', 'late');
        $roster = $this->getJson("/api/sessions/{$session->id}")->assertOk()->json('data.roster');
        $this->assertSame([$alice->id], array_column(array_column($roster, 'student'), 'id'));
        $this->getJson("/api/attendance/{$aliceRecord->id}/corrections")->assertOk();
        $this->getJson("/api/attendance/{$bobRecord->id}/corrections")->assertNotFound();
        $this->patchJson("/api/attendance/{$aliceRecord->id}", ['status' => 'present', 'reason' => 'I was on time'])->assertForbidden();
        $this->postJson("/api/groups/{$group->id}/sessions", ['session_date' => now()->toDateString()])->assertForbidden();
    }

    public function test_another_teacher_cannot_reach_the_group_attendance(): void
    {
        [, $teacher] = $this->teacherAccount();
        [$otherUser] = $this->teacherAccount();
        $group = $this->groupOf($teacher);
        $session = GroupSession::factory()->create(['group_id' => $group->id]);
        [, $student] = $this->studentAccount();
        $this->enroll($student, $group);
        $record = AttendanceRecord::query()->create(['session_id' => $session->id, 'student_id' => $student->id, 'status' => 'present']);
        $this->actingAs($otherUser, 'web');

        $this->getJson("/api/groups/{$group->id}/sessions")->assertNotFound();
        $this->getJson("/api/sessions/{$session->id}")->assertNotFound();
        $this->postJson("/api/sessions/{$session->id}/attendance", ['records' => [['student_id' => $student->id, 'status' => 'absent']]])->assertNotFound();
        $this->patchJson("/api/attendance/{$record->id}", ['status' => 'absent', 'reason' => 'Changing it'])->assertNotFound();
    }
}
