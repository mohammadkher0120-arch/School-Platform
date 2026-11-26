<?php

declare(strict_types=1);

namespace Tests\Feature\Courses;

use App\Models\Course;
use App\Models\Group;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\InteractsWithInstitute;
use Tests\TestCase;

final class CourseTest extends TestCase
{
    use DatabaseTransactions, InteractsWithInstitute;

    public function test_the_administrator_creates_reads_updates_and_deletes_a_course(): void
    {
        $admin = $this->admin();

        $id = $this->actingAs($admin, 'web')->postJson('/api/courses', [
            'code' => 'ENG-B1', 'name' => ' English B1 ', 'description' => '', 'default_price' => '120.50', 'duration_hours' => 40,
        ])->assertCreated()
            ->assertJsonPath('data.name', 'English B1')
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.default_price', '120.50')
            ->assertJsonPath('data.is_active', true)
            ->json('data.id');

        $this->getJson("/api/courses/{$id}")->assertOk()->assertJsonPath('data.groups_count', 0);
        $this->patchJson("/api/courses/{$id}", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->deleteJson("/api/courses/{$id}")->assertNoContent();
        $this->assertDatabaseMissing('courses', ['id' => $id]);
    }

    public function test_validation_rejects_bad_prices_codes_and_unknown_fields(): void
    {
        $this->actingAs($this->admin(), 'web');

        $this->postJson('/api/courses', ['code' => 'bad code', 'name' => 'X', 'default_price' => 10])
            ->assertUnprocessable()->assertJsonValidationErrors(['code', 'default_price']);
        $this->postJson('/api/courses', ['code' => 'OK', 'name' => 'X', 'default_price' => '10.555'])
            ->assertUnprocessable()->assertJsonValidationErrors('default_price');
        $this->postJson('/api/courses', ['code' => 'OK', 'name' => 'X', 'default_price' => '10', 'teacher' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('payload');
        $this->patchJson('/api/courses/'.Course::factory()->create()->id, [])
            ->assertUnprocessable()->assertJsonValidationErrors('payload');
    }

    public function test_a_duplicate_code_is_a_conflict(): void
    {
        $existing = Course::factory()->create();

        $this->actingAs($this->admin(), 'web')
            ->postJson('/api/courses', ['code' => $existing->code, 'name' => 'Copy', 'default_price' => '1.00'])
            ->assertConflict()
            ->assertJsonPath('error_code', 'course_code_taken');
    }

    public function test_a_course_with_groups_cannot_be_deleted(): void
    {
        $group = Group::factory()->create();

        $this->actingAs($this->admin(), 'web')->deleteJson("/api/courses/{$group->course_id}")
            ->assertConflict()->assertJsonPath('error_code', 'resource_in_use');
    }

    public function test_teachers_and_students_read_the_catalog_but_cannot_change_it(): void
    {
        [$teacher] = $this->teacherAccount();
        [$student] = $this->studentAccount();
        $course = Course::factory()->create();

        foreach ([$teacher, $student] as $user) {
            $this->actingAs($user, 'web')->getJson('/api/courses')->assertOk();
            $this->actingAs($user, 'web')->postJson('/api/courses', ['code' => 'X1', 'name' => 'X', 'default_price' => '1'])
                ->assertForbidden()->assertJsonPath('error_code', 'forbidden');
            $this->actingAs($user, 'web')->patchJson("/api/courses/{$course->id}", ['name' => 'Y'])->assertForbidden();
            $this->actingAs($user, 'web')->deleteJson("/api/courses/{$course->id}")->assertForbidden();
        }
    }

    public function test_the_list_filters_searches_and_pages_by_keyset(): void
    {
        $this->actingAs($this->admin(), 'web');
        $marker = 'Keyset'.random_int(1000, 9999);
        Course::factory()->count(52)->sequence(fn ($sequence) => ['name' => sprintf('%s %03d', $marker, $sequence->index)])->create();
        Course::factory()->inactive()->create(['name' => $marker.' inactive']);

        $first = $this->getJson('/api/courses?search='.urlencode(strtolower($marker)).'&is_active=true')->assertOk();
        $this->assertCount(50, $first->json('data'));
        $this->assertSame($marker.' 000', $first->json('data.0.name'));
        $next = $first->json('meta.next_after_id');
        $this->assertNotNull($next);

        $second = $this->getJson('/api/courses?search='.urlencode(strtolower($marker)).'&is_active=true&after_id='.$next)->assertOk();
        $this->assertSame([$marker.' 050', $marker.' 051'], array_column($second->json('data'), 'name'));
        $this->assertNull($second->json('meta.next_after_id'));

        $this->getJson('/api/courses?unknown=1')->assertUnprocessable()->assertJsonValidationErrors('after_id');
    }
}
