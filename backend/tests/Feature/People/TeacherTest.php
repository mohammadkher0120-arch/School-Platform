<?php

declare(strict_types=1);

namespace Tests\Feature\People;

use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\InteractsWithInstitute;
use Tests\TestCase;

final class TeacherTest extends TestCase
{
    use DatabaseTransactions, InteractsWithInstitute;

    public function test_creating_a_teacher_with_an_account_links_a_teacher_login(): void
    {
        $email = 'mona.'.random_int(1000, 9999).'@institute.test';

        $id = $this->actingAs($this->admin(), 'web')->postJson('/api/teachers', [
            'full_name' => 'Mona Salem', 'phone' => '+962 7 9999 1111', 'specialization' => 'English',
            'account' => ['email' => $email, 'password' => 'teacher-password-1'],
        ])->assertCreated()->assertJsonPath('data.email', $email)->json('data.id');

        $user = User::query()->where('email', $email)->firstOrFail();
        $this->assertTrue($user->hasRole('teacher'));
        $this->assertSame($user->id, Teacher::query()->findOrFail($id)->user_id);

        $this->postJson('/api/auth/logout');
        $this->postJson('/api/auth/login', ['email' => $email, 'password' => 'teacher-password-1'])
            ->assertOk()->assertJsonPath('data.teacher_id', $id);
    }

    public function test_an_email_already_in_use_is_a_conflict_and_nothing_is_created(): void
    {
        $existing = User::factory()->create();
        $before = Teacher::query()->count();

        $this->actingAs($this->admin(), 'web')->postJson('/api/teachers', [
            'full_name' => 'Duplicate', 'account' => ['email' => strtoupper($existing->email), 'password' => 'teacher-password-1'],
        ])->assertConflict()->assertJsonPath('error_code', 'email_taken');
        $this->assertSame($before, Teacher::query()->count());
    }

    public function test_the_administrator_lists_and_deactivates_teachers(): void
    {
        $teacher = Teacher::factory()->create(['full_name' => 'Zeta Unique Teacher']);
        $this->actingAs($this->admin(), 'web');

        $this->getJson('/api/teachers?search=zeta%20unique')->assertOk()->assertJsonPath('data.0.id', $teacher->id);
        $this->patchJson("/api/teachers/{$teacher->id}", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->getJson("/api/teachers/{$teacher->id}")->assertOk()->assertJsonPath('data.groups_count', 0);
    }

    public function test_teachers_and_students_cannot_manage_teachers(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [$studentUser] = $this->studentAccount();

        foreach ([$teacherUser, $studentUser] as $user) {
            $this->actingAs($user, 'web')->getJson('/api/teachers')->assertForbidden();
            $this->actingAs($user, 'web')->getJson("/api/teachers/{$teacher->id}")->assertForbidden();
            $this->actingAs($user, 'web')->postJson('/api/teachers', ['full_name' => 'X'])->assertForbidden();
        }
    }
}
