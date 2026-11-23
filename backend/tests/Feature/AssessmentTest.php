<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Tests\Support\PostgresSchemaInvariantTestCase;

class AssessmentTest extends PostgresSchemaInvariantTestCase
{
    private const VIEW = 'academic.assessments.view';

    private const MANAGE = 'academic.assessments.manage';

    public function test_assessment_routes_require_session_permissions_and_csrf(): void
    {
        $context = $this->context();
        $path = $this->path($context);
        $payload = $this->payload($context);
        $this->get($path)->assertUnauthorized();
        $this->postJson($path, $payload)->assertUnauthorized();

        $this->signIn('school_admin', self::VIEW);
        $this->getJson($path)->assertOk();
        $this->postJson($path, $payload)->assertForbidden();
        $this->signIn('teacher', self::VIEW);
        $this->postJson($path, $payload)->assertForbidden();
        $this->patchJson($path.'/1', ['title' => 'Updated'])->assertForbidden();

        $this->signIn('school_admin', self::MANAGE);
        $this->app->instance(
            PreventRequestForgery::class,
            new class($this->app, $this->app->make(Encrypter::class)) extends PreventRequestForgery
            {
                protected function runningUnitTests(): bool
                {
                    return false;
                }
            },
        );
        $this->postJson($path, $payload)->assertStatus(419);
        $this->patchJson($path.'/1', ['title' => 'Updated'])->assertStatus(419);
        $this->assertDatabaseCount('assessments', 0);
    }

    public function test_creates_lists_and_updates_an_assessment_in_its_own_scope(): void
    {
        $context = $this->context();
        $path = $this->path($context);
        $this->signIn('school_admin', self::VIEW, self::MANAGE);
        $id = $this->postJson($path, $this->payload($context) + ['category' => 'Practical: "Oral"'])
            ->assertCreated()->assertJsonPath('data.maximum_score', '25.5000')
            ->assertJsonPath('data.subject_id', $context['subject'])->json('data.id');

        $otherSection = $this->createClassSection($context['year'], $context['grade']);
        $otherTerm = $this->createAcademicTerm($context['year'], ['term_order' => 2]);
        foreach ([['section' => $otherSection], ['term' => $otherTerm]] as $scope) {
            $otherPath = $this->path(array_replace($context, $scope));
            $this->getJson($otherPath)->assertOk()->assertExactJson(['data' => [], 'meta' => ['next_after_id' => null]]);
            $this->patchJson($otherPath.'/'.$id, ['title' => 'Wrong scope'])->assertNotFound();
        }
        $this->patchJson($path.'/'.$id, ['subject_id' => $context['subject']])->assertUnprocessable();
        $this->patchJson($path.'/'.$id, ['title' => 'Revised', 'category' => null, 'maximum_score' => '20.1250'])
            ->assertOk()->assertJsonPath('data.maximum_score', '20.1250');
        $this->getJson($path)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.title', 'Revised')->assertJsonPath('data.0.category', null)
            ->assertJsonMissingPath('data.0.term_start_date');
    }

    public function test_rejects_invalid_context_electives_and_out_of_curriculum_subjects(): void
    {
        $context = $this->context();
        $path = $this->path($context);
        $this->signIn('school_admin', self::MANAGE, 'academic.curriculum.manage');
        $otherYear = $this->createAcademicYear();
        foreach (['term' => $this->createAcademicTerm($otherYear), 'section' => $this->createClassSection($otherYear, $context['grade'])] as $key => $id) {
            $this->postJson($this->path(array_replace($context, [$key => $id])), $this->payload($context))->assertNotFound();
        }

        $elective = $this->createSubject();
        $this->createCurriculumSubject($context['year'], $context['grade'], $elective, ['is_elective' => true]);
        $otherGrade = $this->createGradeLevel($context['stage'], ['level_order' => 2]);
        $outOfCurriculum = $this->createSubject();
        $this->createCurriculumSubject($context['year'], $otherGrade, $outOfCurriculum);
        foreach ([$elective, $outOfCurriculum] as $subject) {
            $this->postJson($path, array_replace($this->payload($context), ['subject_id' => $subject]))
                ->assertUnprocessable()->assertJsonValidationErrors('subject_id');
        }

        $id = $this->postJson($path, $this->payload($context))->assertCreated()->json('data.id');
        $assessment = DB::table('assessments')->where('id', $id);
        $this->assertForeignKeyViolation(fn () => $assessment->update(['subject_id' => $outOfCurriculum]), 'fk_assessments_curriculum');
        $this->assertForeignKeyViolation(fn () => $assessment->update(['subject_id' => $elective]), 'fk_assessments_curriculum');
        $curriculumPath = "/api/academic/years/{$context['year']}/grades/{$context['grade']}/curriculum-subjects/{$context['curriculum']}";
        $this->patchJson($curriculumPath, ['is_elective' => true])->assertConflict();
        $this->assertDatabaseHas('curriculum_subjects', ['id' => $context['curriculum'], 'is_elective' => false]);
        $this->assertDatabaseCount('assessments', 1);
    }

    public function test_validates_dates_scores_and_payload_and_rejects_writes_when_year_or_term_is_locked(): void
    {
        $context = $this->context();
        $path = $this->path($context);
        $payload = $this->payload($context);
        $this->signIn('school_admin', self::MANAGE);
        foreach (['2026-08-31', '2027-01-16', '2026-11-31'] as $date) {
            $this->postJson($path, array_replace($payload, ['scheduled_date' => $date]))
                ->assertUnprocessable()->assertJsonValidationErrors('scheduled_date');
        }
        foreach ([0, -5, '1.00001', '100000000', ' '] as $score) {
            $this->postJson($path, array_replace($payload, ['maximum_score' => $score]))
                ->assertUnprocessable()->assertJsonValidationErrors('maximum_score');
        }
        $this->postJson($path, $payload + ['academic_year_id' => $context['year']])->assertUnprocessable();
        $id = $this->postJson($path, array_replace($payload, ['scheduled_date' => '2026-09-01']))->assertCreated()->json('data.id');
        $this->patchJson($path.'/'.$id, ['scheduled_date' => '2027-01-15'])->assertOk();
        $this->patchJson($path.'/'.$id, ['scheduled_date' => '2027-01-16'])->assertUnprocessable();
        foreach (['academic_years' => 'year', 'academic_terms' => 'term'] as $table => $key) {
            $parent = DB::table($table)->where('id', $context[$key]);
            $parent->update(['is_locked' => true]);
            $this->postJson($path, $payload)->assertConflict();
            $this->patchJson($path.'/'.$id, ['title' => 'Locked'])->assertConflict();
            $parent->update(['is_locked' => false]);
        }
        $this->assertDatabaseHas('assessments', ['id' => $id, 'title' => $payload['title'], 'scheduled_date' => '2027-01-15']);
        $this->assertDatabaseCount('assessments', 1);
    }

    public function test_term_date_changes_keep_existing_assessments_valid_even_in_sql(): void
    {
        $context = $this->context();
        $this->signIn('school_admin', self::MANAGE, 'academic.terms.manage');
        $id = $this->postJson($this->path($context), $this->payload($context))->assertCreated()->json('data.id');
        $termPath = "/api/academic/years/{$context['year']}/terms/{$context['term']}";
        $this->patchJson($termPath, ['end_date' => '2026-10-14'])->assertConflict()
            ->assertExactJson(['message' => 'The academic term dates would exclude an existing assessment.']);
        $this->assertCheckViolation(fn () => DB::table('academic_terms')->where('id', $context['term'])
            ->update(['start_date' => '2026-10-16']), 'chk_assessments_term_date');
        $this->assertDatabaseHas('academic_terms', ['id' => $context['term'], 'start_date' => '2026-09-01', 'end_date' => '2027-01-15']);
        $this->patchJson($termPath, ['end_date' => '2026-12-15'])->assertOk();
        $this->assertDatabaseHas('assessments', ['id' => $id, 'scheduled_date' => '2026-10-15', 'term_end_date' => '2026-12-15']);
    }

    private function context(): array
    {
        $year = $this->createAcademicYear();
        $term = $this->createAcademicTerm($year);
        $stage = $this->createEducationalStage(['code' => 'primary']);
        $grade = $this->createGradeLevel($stage);
        $section = $this->createClassSection($year, $grade);
        $subject = $this->createSubject();
        $curriculum = $this->createCurriculumSubject($year, $grade, $subject);

        return compact('year', 'term', 'stage', 'grade', 'section', 'subject', 'curriculum');
    }

    private function path(array $context): string
    {
        return "/api/academic/years/{$context['year']}/terms/{$context['term']}/sections/{$context['section']}/assessments";
    }

    private function payload(array $context): array
    {
        return ['subject_id' => $context['subject'], 'title' => 'October assessment', 'scheduled_date' => '2026-10-15', 'maximum_score' => 25.5];
    }

    private function signIn(string $roleName, string ...$permissions): void
    {
        $user = User::factory()->create();
        $role = Role::query()->where('name', $roleName)->first()
            ?? Role::query()->forceCreate(['name' => $roleName, 'display_name_ar' => 'دور اختبار', 'is_system' => $roleName === 'school_admin']);
        $user->roles()->attach($role);
        $role->permissions()->sync(array_map(
            fn (string $name): int => (Permission::query()->where('name', $name)->first()
                ?? Permission::query()->forceCreate(['name' => $name, 'group' => 'academic', 'display_name_ar' => 'صلاحية اختبار']))->id,
            $permissions,
        ));
        $this->actingAs($user, 'web');
    }
}
