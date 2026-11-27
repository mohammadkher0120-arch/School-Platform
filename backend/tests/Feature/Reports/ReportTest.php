<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Models\AttendanceRecord;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\GroupSession;
use App\Models\HomeworkAssignment;
use App\Models\HomeworkSubmission;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\InteractsWithInstitute;
use Tests\TestCase;

final class ReportTest extends TestCase
{
    use DatabaseTransactions, InteractsWithInstitute;

    public function test_the_transcript_counts_only_published_results(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [$otherTeacherUser, $otherTeacher] = $this->teacherAccount();
        [$studentUser, $student] = $this->studentAccount();
        $group = $this->groupOf($teacher);
        $otherGroup = $this->groupOf($otherTeacher);
        $this->enroll($student, $group);
        $this->enroll($student, $otherGroup);

        $published = HomeworkAssignment::factory()->create(['group_id' => $group->id, 'max_score' => '10.00', 'results_published_at' => now()]);
        $hidden = HomeworkAssignment::factory()->create(['group_id' => $group->id, 'max_score' => '10.00']);
        foreach ([[$published, '8.00'], [$hidden, '2.00']] as [$assignment, $score]) {
            HomeworkSubmission::factory()->create(['assignment_id' => $assignment->id, 'student_id' => $student->id, 'score' => $score, 'graded_by' => $teacherUser->id, 'graded_at' => now()]);
        }
        $exam = Exam::factory()->create(['group_id' => $group->id, 'max_score' => '20.00', 'results_published_at' => now()]);
        ExamMark::query()->create(['exam_id' => $exam->id, 'student_id' => $student->id, 'score' => '16.00']);
        $session = GroupSession::factory()->create(['group_id' => $group->id]);
        AttendanceRecord::query()->create(['session_id' => $session->id, 'student_id' => $student->id, 'status' => 'late']);

        $own = $this->actingAs($studentUser, 'web')->getJson("/api/students/{$student->id}/transcript")->assertOk()->json('data');
        $this->assertCount(2, $own['groups']);
        $line = collect($own['groups'])->firstWhere('group.id', $group->id);
        $this->assertSame('8.00', collect($line['homework'])->firstWhere('id', $published->id)['score']);
        $this->assertNull(collect($line['homework'])->firstWhere('id', $hidden->id)['score'], 'An unpublished grade never reaches a transcript.');
        $this->assertSame('16.00', $line['exams'][0]['score']);
        $this->assertEquals(80.0, $line['percentage']);
        $this->assertSame(['present' => 0, 'late' => 1, 'absent' => 0, 'excused' => 0, 'sessions' => 1, 'rate' => 100], $line['attendance']);

        $this->actingAs($teacherUser, 'web')->getJson("/api/students/{$student->id}/transcript")->assertOk()->assertJsonCount(1, 'data.groups')->assertJsonPath('data.groups.0.group.id', $group->id);
        $this->actingAs($this->admin(), 'web')->getJson("/api/students/{$student->id}/transcript")->assertOk()->assertJsonCount(2, 'data.groups');
        [$strangerUser] = $this->studentAccount();
        $this->actingAs($strangerUser, 'web')->getJson("/api/students/{$student->id}/transcript")->assertForbidden();
        $this->actingAs($otherTeacherUser, 'web')->getJson("/api/students/{$student->id}/transcript")->assertOk()->assertJsonPath('data.groups.0.group.id', $otherGroup->id);
    }

    public function test_group_spreadsheets_open_in_excel(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [$studentUser, $student] = $this->studentAccount();
        $student->forceFill(['full_name' => 'سارة خالد'])->save();
        $group = $this->groupOf($teacher, ['name' => 'بايثون']);
        $this->enroll($student, $group);
        $session = GroupSession::factory()->create(['group_id' => $group->id, 'session_date' => '2026-11-20']);
        AttendanceRecord::query()->create(['session_id' => $session->id, 'student_id' => $student->id, 'status' => 'absent']);
        $exam = Exam::factory()->create(['group_id' => $group->id, 'title' => 'Quiz', 'max_score' => '20.00']);
        ExamMark::query()->create(['exam_id' => $exam->id, 'student_id' => $student->id, 'score' => '15.00']);
        $this->actingAs($teacherUser, 'web');

        $attendance = $this->get("/api/groups/{$group->id}/reports/attendance")->assertOk();
        $csv = $attendance->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('2026-11-20', $csv);
        $this->assertStringContainsString('"سارة خالد",غائب,0,0,1,0', $csv);
        $this->assertStringContainsString("filename*=utf-8''", (string) $attendance->headers->get('Content-Disposition'));

        $grades = $this->get("/api/groups/{$group->id}/reports/grades")->assertOk()->streamedContent();
        $this->assertStringContainsString('امتحان: Quiz (من 20)', $grades);
        $this->assertStringContainsString(',15.00,75%', $grades, 'Staff spreadsheets show results whether published or not.');

        $this->actingAs($studentUser, 'web')->get("/api/groups/{$group->id}/reports/grades")->assertForbidden();
    }

    public function test_a_certificate_needs_a_completed_enrollment(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [$studentUser, $student] = $this->studentAccount();
        [$otherUser] = $this->studentAccount();
        $group = $this->groupOf($teacher);
        $active = $this->enroll($student, $group);
        $this->actingAs($studentUser, 'web');

        $this->getJson("/api/enrollments/{$active->id}/certificate")->assertConflict()->assertJsonPath('error_code', 'enrollment_not_completed');
        $active->forceFill(['status' => 'completed'])->save();
        $this->getJson("/api/enrollments/{$active->id}/certificate")->assertOk()
            ->assertJsonPath('data.student.id', $student->id)
            ->assertJsonPath('data.teacher_name', $teacher->full_name)
            ->assertJsonPath('data.certificate_number', 'CERT-'.$active->enrolled_at->format('Y').'-'.str_pad((string) $active->id, 6, '0', STR_PAD_LEFT));
        $this->actingAs($teacherUser, 'web')->getJson("/api/enrollments/{$active->id}/certificate")->assertOk();
        $this->actingAs($otherUser, 'web')->getJson("/api/enrollments/{$active->id}/certificate")->assertNotFound();
    }
}
