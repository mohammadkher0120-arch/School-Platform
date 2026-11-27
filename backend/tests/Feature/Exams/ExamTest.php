<?php

declare(strict_types=1);

namespace Tests\Feature\Exams;

use App\Models\Exam;
use App\Models\ExamMark;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\InteractsWithInstitute;
use Tests\TestCase;

final class ExamTest extends TestCase
{
    use DatabaseTransactions, InteractsWithInstitute;

    public function test_recording_marks_and_correcting_one(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [, $alice] = $this->studentAccount();
        [, $bob] = $this->studentAccount();
        $group = $this->groupOf($teacher);
        $this->enroll($alice, $group);
        $this->enroll($bob, $group);
        $this->actingAs($teacherUser, 'web');

        $exam = $this->postJson("/api/groups/{$group->id}/exams", ['title' => 'Midterm', 'exam_date' => now()->toDateString(), 'max_score' => 50])
            ->assertCreated()->assertJsonPath('data.max_score', '50.00')->json('data.id');

        $this->postJson("/api/exams/{$exam}/marks", ['marks' => [['student_id' => $alice->id, 'score' => 51]]])
            ->assertUnprocessable()->assertJsonValidationErrors('marks.0.score');
        $this->postJson("/api/exams/{$exam}/marks", ['marks' => [['student_id' => $alice->id, 'score' => 10, 'is_absent' => true]]])
            ->assertUnprocessable()->assertJsonValidationErrors('marks.0.score');
        $roster = $this->postJson("/api/exams/{$exam}/marks", ['marks' => [
            ['student_id' => $alice->id, 'score' => 42.5],
            ['student_id' => $bob->id, 'is_absent' => true],
        ]])->assertOk()->json('data');
        $byStudent = array_column(array_map(static fn (array $row): array => ['id' => $row['student']['id'], 'mark' => $row['mark']], $roster), 'mark', 'id');
        $this->assertSame('42.50', $byStudent[$alice->id]['score']);
        $this->assertTrue($byStudent[$bob->id]['is_absent']);

        $this->postJson("/api/exams/{$exam}/marks", ['marks' => [['student_id' => $alice->id, 'score' => '42.50']]])->assertOk();
        $this->postJson("/api/exams/{$exam}/marks", ['marks' => [['student_id' => $alice->id, 'score' => 40]]])
            ->assertConflict()->assertJsonPath('error_code', 'correction_required');

        $bobMark = ExamMark::query()->where('student_id', $bob->id)->firstOrFail();
        $this->patchJson("/api/marks/{$bobMark->id}", ['score' => 35, 'is_absent' => false, 'reason' => 'Sat the make-up exam'])
            ->assertOk()->assertJsonPath('data.score', '35.00')->assertJsonPath('data.is_absent', false);
        $this->getJson("/api/marks/{$bobMark->id}/corrections")->assertOk()
            ->assertJsonPath('data.0.old_value', null)->assertJsonPath('data.0.new_value', '35.00');

        $this->patchJson("/api/exams/{$exam}", ['max_score' => 40])->assertConflict()->assertJsonPath('error_code', 'max_score_below_marks');
        $this->deleteJson("/api/exams/{$exam}")->assertConflict()->assertJsonPath('error_code', 'resource_in_use');
    }

    public function test_students_see_their_own_mark_only(): void
    {
        [, $teacher] = $this->teacherAccount();
        [$aliceUser, $alice] = $this->studentAccount();
        [, $bob] = $this->studentAccount();
        $group = $this->groupOf($teacher);
        $this->enroll($alice, $group);
        $this->enroll($bob, $group);
        $exam = Exam::factory()->create(['group_id' => $group->id]);
        ExamMark::query()->create(['exam_id' => $exam->id, 'student_id' => $alice->id, 'score' => '18.00']);
        $bobMark = ExamMark::query()->create(['exam_id' => $exam->id, 'student_id' => $bob->id, 'score' => '11.00']);
        $this->actingAs($aliceUser, 'web');

        // Until the teacher publishes, the mark stays hidden.
        $this->getJson("/api/groups/{$group->id}/exams")->assertOk()->assertJsonPath('data.0.my_mark', null)->assertJsonPath('data.0.results_published', false);
        $this->assertNull($this->getJson("/api/exams/{$exam->id}/marks")->assertOk()->json('data.0.mark'));
        $this->postJson("/api/exams/{$exam->id}/publish")->assertForbidden();
        $exam->forceFill(['results_published_at' => now()])->save();

        $this->getJson("/api/groups/{$group->id}/exams")->assertOk()->assertJsonPath('data.0.my_mark.score', '18.00');
        $rows = $this->getJson("/api/exams/{$exam->id}/marks")->assertOk()->json('data');
        $this->assertCount(1, $rows);
        $this->assertSame($alice->id, $rows[0]['student']['id']);
        $this->getJson("/api/marks/{$bobMark->id}/corrections")->assertNotFound();
        $this->postJson("/api/exams/{$exam->id}/marks", ['marks' => [['student_id' => $alice->id, 'score' => 20]]])->assertForbidden();
        $this->patchJson("/api/exams/{$exam->id}", ['title' => 'Mine now'])->assertForbidden();
    }

    public function test_another_teacher_cannot_reach_the_exam(): void
    {
        [, $teacher] = $this->teacherAccount();
        [$otherUser] = $this->teacherAccount();
        $exam = Exam::factory()->create(['group_id' => $this->groupOf($teacher)->id]);
        $this->actingAs($otherUser, 'web');

        $this->getJson("/api/exams/{$exam->id}")->assertNotFound();
        $this->getJson("/api/exams/{$exam->id}/marks")->assertNotFound();
        $this->deleteJson("/api/exams/{$exam->id}")->assertNotFound();
    }
}
