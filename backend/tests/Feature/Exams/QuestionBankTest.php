<?php

declare(strict_types=1);

namespace Tests\Feature\Exams;

use App\Models\BankQuestion;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamQuestion;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\InteractsWithInstitute;
use Tests\TestCase;

final class QuestionBankTest extends TestCase
{
    use DatabaseTransactions, InteractsWithInstitute;

    public function test_teachers_share_the_bank_of_the_courses_they_teach(): void
    {
        [$monaUser, $mona] = $this->teacherAccount();
        [$khaledUser, $khaled] = $this->teacherAccount();
        [$outsiderUser, $outsider] = $this->teacherAccount();
        [$studentUser] = $this->studentAccount();
        $group = $this->groupOf($mona);
        $this->groupOf($khaled, ['course_id' => $group->course_id]);
        $this->groupOf($outsider);
        $question = ['course_id' => $group->course_id, 'kind' => 'single', 'body' => '2 + 2 =', 'points' => 2, 'options' => [['body' => '4', 'is_correct' => true], ['body' => '5']]];

        $this->actingAs($monaUser, 'web');
        $this->postJson('/api/question-bank', [...$question, 'options' => [['body' => '4']]])->assertUnprocessable()->assertJsonValidationErrors('options');
        $this->postJson('/api/question-bank', ['course_id' => $group->course_id, 'kind' => 'text', 'body' => 'Explain', 'points' => 3, 'options' => [['body' => 'x']]])
            ->assertUnprocessable()->assertJsonValidationErrors('options');
        $id = $this->postJson('/api/question-bank', $question)->assertCreated()
            ->assertJsonPath('data.points', '2.00')->assertJsonPath('data.options.0.is_correct', true)->assertJsonPath('data.can_edit', true)->json('data.id');

        // Khaled teaches the same course: he sees the question but cannot change Mona's.
        $this->actingAs($khaledUser, 'web')->getJson("/api/question-bank?course_id={$group->course_id}")->assertOk()
            ->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.can_edit', false);
        $this->putJson("/api/question-bank/{$id}", $question)->assertForbidden();
        $this->actingAs($outsiderUser, 'web')->getJson('/api/question-bank')->assertOk()->assertJsonCount(0, 'data');
        $this->putJson("/api/question-bank/{$id}", $question)->assertNotFound();
        $this->postJson('/api/question-bank', $question)->assertUnprocessable()->assertJsonValidationErrors('course_id');
        $this->actingAs($studentUser, 'web')->getJson('/api/question-bank')->assertForbidden();

        $this->actingAs($monaUser, 'web')->getJson('/api/question-bank?search=2%20%2B&kind=single')->assertOk()->assertJsonCount(1, 'data');
        $this->putJson("/api/question-bank/{$id}", [...$question, 'kind' => 'text', 'options' => [], 'body' => 'Why?'])->assertOk()
            ->assertJsonPath('data.kind', 'text')->assertJsonPath('data.options', []);
        $this->actingAs($this->admin(), 'web')->deleteJson("/api/question-bank/{$id}")->assertNoContent();
        $this->assertNull(BankQuestion::query()->find($id));
    }

    public function test_each_student_sees_a_stable_order_of_their_own(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [$aliceUser, $alice] = $this->studentAccount();
        $group = $this->groupOf($teacher);
        $this->enroll($alice, $group);
        $exam = Exam::factory()->online()->create(['group_id' => $group->id, 'shuffle_questions' => true, 'shuffle_options' => true]);
        foreach (range(1, 8) as $position) {
            $question = ExamQuestion::query()->create(['exam_id' => $exam->id, 'position' => $position, 'kind' => 'single', 'body' => "Q$position", 'points' => '1']);
            foreach (range(1, 4) as $option) {
                $question->options()->create(['position' => $option, 'body' => "O$option", 'is_correct' => $option === 1]);
            }
        }
        $canonical = $exam->questions()->pluck('id')->all();

        $this->actingAs($aliceUser, 'web');
        $first = $this->postJson("/api/exams/{$exam->id}/attempt")->assertCreated()->json('data');
        $order = array_column($first['questions'], 'id');
        $this->assertNotNull(ExamAttempt::query()->findOrFail($first['id'])->shuffle_seed);
        $this->assertEqualsCanonicalizing($canonical, $order);
        $again = $this->getJson("/api/exams/{$exam->id}/attempt")->assertOk()->json('data');
        $this->assertSame($order, array_column($again['questions'], 'id'), 'The order never changes between loads.');
        $this->assertSame(array_column($first['questions'][0]['options'], 'id'), array_column($again['questions'][0]['options'], 'id'));

        // Another seed gives another order (eight questions: the chance of a tie is 1 in 40,320).
        $seed = (int) ExamAttempt::query()->whereKey($first['id'])->value('shuffle_seed');
        ExamAttempt::query()->whereKey($first['id'])->update(['shuffle_seed' => $seed + 1]);
        $reseeded = $this->getJson("/api/exams/{$exam->id}/attempt")->assertOk()->json('data');
        $this->assertNotSame($order, array_column($reseeded['questions'], 'id'));

        $this->actingAs($teacherUser, 'web')->getJson("/api/attempts/{$first['id']}")->assertOk()
            ->assertJsonPath('data.questions.0.id', $canonical[0]);
    }

    public function test_shuffling_is_an_online_setting(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        $group = $this->groupOf($teacher);
        $this->actingAs($teacherUser, 'web');

        $this->postJson("/api/groups/{$group->id}/exams", ['title' => 'Paper', 'exam_date' => '2026-12-01', 'max_score' => 10, 'shuffle_questions' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('shuffle_questions');
        $id = $this->postJson("/api/groups/{$group->id}/exams", [
            'mode' => 'online', 'title' => 'Quiz', 'max_score' => 10, 'opens_at' => now()->toIso8601String(), 'closes_at' => now()->addDay()->toIso8601String(),
            'duration_minutes' => 20, 'shuffle_questions' => true,
        ])->assertCreated()->assertJsonPath('data.shuffle_questions', true)->assertJsonPath('data.shuffle_options', false)->json('data.id');
        $this->patchJson("/api/exams/{$id}", ['shuffle_options' => true])->assertOk()->assertJsonPath('data.shuffle_options', true);
    }
}
