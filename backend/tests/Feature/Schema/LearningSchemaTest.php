<?php

declare(strict_types=1);

namespace Tests\Feature\Schema;

use App\Models\AttendanceRecord;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\Group;
use App\Models\GroupSession;
use App\Models\HomeworkAssignment;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\AssertsSqlState;
use Tests\TestCase;

final class LearningSchemaTest extends TestCase
{
    use AssertsSqlState, DatabaseTransactions;

    public function test_a_material_is_either_a_file_or_a_link(): void
    {
        $group = Group::factory()->create();
        $row = ['group_id' => $group->id, 'uploaded_by' => User::factory()->create()->id, 'title' => 'X'];

        $this->assertSqlState('23514', fn () => DB::table('group_materials')->insert($row + ['type' => 'link', 'file_path' => 'a.pdf']), 'chk_group_materials_source');
        $this->assertSqlState('23514', fn () => DB::table('group_materials')->insert($row + ['type' => 'pdf', 'external_url' => 'https://x.test']), 'chk_group_materials_source');
        $this->assertSqlState('23514', fn () => DB::table('group_materials')->insert($row + ['type' => 'audio', 'file_path' => 'a.mp3']), 'chk_group_materials_type');
    }

    public function test_one_submission_per_student_and_it_must_have_content(): void
    {
        $assignment = HomeworkAssignment::factory()->create();
        $student = Student::factory()->create();
        DB::table('homework_submissions')->insert(['assignment_id' => $assignment->id, 'student_id' => $student->id, 'body' => 'x']);

        $this->assertSqlState('23505', fn () => DB::table('homework_submissions')->insert(['assignment_id' => $assignment->id, 'student_id' => $student->id, 'body' => 'y']), 'uq_homework_submissions_assignment_student');
        $this->assertSqlState('23514', fn () => DB::table('homework_submissions')->insert(['assignment_id' => $assignment->id, 'student_id' => Student::factory()->create()->id]), 'chk_homework_submissions_content');
    }

    public function test_correction_histories_are_append_only(): void
    {
        $session = GroupSession::factory()->create();
        $record = AttendanceRecord::query()->create(['session_id' => $session->id, 'student_id' => Student::factory()->create()->id, 'status' => 'absent']);
        $user = User::factory()->create();
        DB::table('attendance_corrections')->insert(['attendance_record_id' => $record->id, 'old_status' => 'absent', 'new_status' => 'late', 'reason' => 'Arrived late', 'corrected_by' => $user->id]);

        $this->assertSqlState('23000', fn () => DB::table('attendance_corrections')->update(['reason' => 'changed']), 'append-only');
        $this->assertSqlState('23000', fn () => DB::table('attendance_corrections')->delete(), 'append-only');
        $this->assertSqlState('23514', fn () => DB::table('attendance_corrections')->insert(['attendance_record_id' => $record->id, 'old_status' => 'late', 'new_status' => 'late', 'reason' => 'none', 'corrected_by' => $user->id]), 'chk_attendance_corrections_change');

        $mark = ExamMark::query()->create(['exam_id' => Exam::factory()->create()->id, 'student_id' => Student::factory()->create()->id, 'score' => '5.00']);
        DB::table('exam_mark_corrections')->insert(['exam_mark_id' => $mark->id, 'old_score' => 5, 'new_score' => 6, 'reason' => 'Re-marked', 'corrected_by' => $user->id]);
        $this->assertSqlState('23000', fn () => DB::table('exam_mark_corrections')->delete(), 'append-only');
    }

    public function test_an_absent_student_has_no_score(): void
    {
        $exam = Exam::factory()->create();
        $student = Student::factory()->create();

        $this->assertSqlState('23514', fn () => DB::table('exam_marks')->insert(['exam_id' => $exam->id, 'student_id' => $student->id, 'score' => 5, 'is_absent' => true]), 'chk_exam_marks_absence');
        $this->assertSqlState('23514', fn () => DB::table('exam_marks')->insert(['exam_id' => $exam->id, 'student_id' => $student->id, 'is_absent' => false]), 'chk_exam_marks_absence');
    }
}
