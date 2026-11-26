<?php

declare(strict_types=1);

namespace Tests\Feature\Materials;

use App\Models\GroupMaterial;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\InteractsWithInstitute;
use Tests\TestCase;

final class MaterialTest extends TestCase
{
    use DatabaseTransactions, InteractsWithInstitute;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_a_teacher_uploads_a_pdf_and_enrolled_students_download_it(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [$studentUser, $student] = $this->studentAccount();
        [$outsiderUser] = $this->studentAccount();
        $group = $this->groupOf($teacher);
        $this->enroll($student, $group);

        $material = $this->actingAs($teacherUser, 'web')->post("/api/groups/{$group->id}/materials", [
            'title' => 'Lecture 1', 'type' => 'pdf', 'file' => UploadedFile::fake()->create('notes.pdf', 200, 'application/pdf'), 'sort_order' => 1,
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.type', 'pdf')->json('data');

        $this->assertNotNull($material['download_path']);
        $stored = GroupMaterial::query()->findOrFail($material['id']);
        Storage::disk('local')->assertExists($stored->file_path);
        $this->assertStringStartsWith('materials/'.$group->id.'/', $stored->file_path);

        $this->actingAs($studentUser, 'web')->getJson("/api/groups/{$group->id}/materials")->assertOk()->assertJsonPath('data.0.id', $material['id']);
        $download = $this->get($material['download_path'])->assertOk();
        $this->assertStringContainsString('attachment', (string) $download->headers->get('Content-Disposition'));

        $this->actingAs($outsiderUser, 'web')->getJson($material['download_path'])->assertNotFound();
        $this->getJson("/api/groups/{$group->id}/materials")->assertNotFound();
    }

    public function test_links_need_a_url_and_files_need_the_right_extension(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        $group = $this->groupOf($teacher);
        $this->actingAs($teacherUser, 'web');

        $this->postJson("/api/groups/{$group->id}/materials", ['title' => 'Video', 'type' => 'link'])
            ->assertUnprocessable()->assertJsonValidationErrors('external_url');
        $this->post("/api/groups/{$group->id}/materials", ['title' => 'Bad', 'type' => 'pdf', 'file' => UploadedFile::fake()->create('clip.mp4', 10)], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->post("/api/groups/{$group->id}/materials", ['title' => 'Bad', 'type' => 'file', 'file' => UploadedFile::fake()->create('virus.exe', 10)], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('file');

        $link = $this->postJson("/api/groups/{$group->id}/materials", ['title' => 'Recording', 'type' => 'link', 'external_url' => 'https://video.example.test/abc'])
            ->assertCreated()->assertJsonPath('data.download_path', null)->json('data.id');
        $this->getJson("/api/materials/{$link}/download")->assertConflict()->assertJsonPath('error_code', 'material_not_a_file');
        $this->patchJson("/api/materials/{$link}", ['external_url' => 'https://video.example.test/new', 'sort_order' => 3])->assertOk()->assertJsonPath('data.sort_order', 3);
    }

    public function test_scheduled_materials_are_hidden_from_students_until_published(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [$studentUser, $student] = $this->studentAccount();
        $group = $this->groupOf($teacher);
        $this->enroll($student, $group);
        $scheduled = GroupMaterial::factory()->create(['group_id' => $group->id, 'uploaded_by' => $teacherUser->id, 'published_at' => now()->addDay()]);

        $this->actingAs($teacherUser, 'web')->getJson("/api/groups/{$group->id}/materials")->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($studentUser, 'web')->getJson("/api/groups/{$group->id}/materials")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/materials/{$scheduled->id}/download")->assertNotFound();
    }

    public function test_another_teacher_and_students_cannot_change_materials(): void
    {
        [, $teacher] = $this->teacherAccount();
        [$otherTeacherUser] = $this->teacherAccount();
        [$studentUser, $student] = $this->studentAccount();
        $group = $this->groupOf($teacher);
        $this->enroll($student, $group);
        $material = GroupMaterial::factory()->create(['group_id' => $group->id]);

        $this->actingAs($otherTeacherUser, 'web')->patchJson("/api/materials/{$material->id}", ['title' => 'X'])->assertNotFound();
        $this->deleteJson("/api/materials/{$material->id}")->assertNotFound();
        $this->postJson("/api/groups/{$group->id}/materials", ['title' => 'X', 'type' => 'link', 'external_url' => 'https://x.test'])->assertNotFound();
        $this->actingAs($studentUser, 'web')->patchJson("/api/materials/{$material->id}", ['title' => 'X'])->assertForbidden();
        $this->deleteJson("/api/materials/{$material->id}")->assertForbidden();
    }

    public function test_deleting_a_material_removes_its_file(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        $group = $this->groupOf($teacher);
        $this->actingAs($teacherUser, 'web');
        $id = $this->post("/api/groups/{$group->id}/materials", ['title' => 'Slides', 'type' => 'file', 'file' => UploadedFile::fake()->create('deck.pptx', 50)], ['Accept' => 'application/json'])
            ->assertCreated()->json('data.id');
        $path = GroupMaterial::query()->findOrFail($id)->file_path;

        $this->deleteJson("/api/materials/{$id}")->assertNoContent();
        Storage::disk('local')->assertMissing($path);
    }
}
