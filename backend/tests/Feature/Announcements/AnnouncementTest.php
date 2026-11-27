<?php

declare(strict_types=1);

namespace Tests\Feature\Announcements;

use App\Models\Announcement;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\InteractsWithInstitute;
use Tests\TestCase;

final class AnnouncementTest extends TestCase
{
    use DatabaseTransactions, InteractsWithInstitute;

    public function test_audiences_visibility_and_notifications(): void
    {
        [$monaUser, $mona] = $this->teacherAccount();
        [$khaledUser, $khaled] = $this->teacherAccount();
        [$aliceUser, $alice] = $this->studentAccount();
        [$bobUser, $bob] = $this->studentAccount();
        $admin = $this->admin();
        $monaGroup = $this->groupOf($mona);
        $khaledGroup = $this->groupOf($khaled);
        $this->enroll($alice, $monaGroup);
        $this->enroll($bob, $khaledGroup);

        $this->actingAs($monaUser, 'web');
        $this->postJson('/api/announcements', ['title' => 'All', 'body' => 'x', 'group_id' => null])->assertUnprocessable()->assertJsonValidationErrors('group_id');
        $this->postJson('/api/announcements', ['title' => 'Theirs', 'body' => 'x', 'group_id' => $khaledGroup->id])->assertUnprocessable()->assertJsonValidationErrors('group_id');
        $groupNote = $this->postJson('/api/announcements', ['title' => 'Quiz moved', 'body' => 'The quiz is on Tuesday.', 'group_id' => $monaGroup->id])
            ->assertCreated()->assertJsonPath('data.group.id', $monaGroup->id)->assertJsonPath('data.can_manage', true)->json('data.id');

        $this->actingAs($admin, 'web');
        $wide = $this->postJson('/api/announcements', ['title' => 'Holiday', 'body' => 'Closed on Friday.', 'group_id' => null, 'is_pinned' => true])
            ->assertCreated()->assertJsonPath('data.group', null)->json('data.id');

        // Alice: the institute's and her group's, pinned first. Bob: only the institute's.
        $this->actingAs($aliceUser, 'web')->getJson('/api/announcements')->assertOk()
            ->assertJsonPath('data.0.id', $wide)->assertJsonPath('data.1.id', $groupNote)->assertJsonPath('data.1.can_manage', false);
        $this->postJson('/api/announcements', ['title' => 'x', 'body' => 'x', 'group_id' => $monaGroup->id])->assertForbidden();
        $this->patchJson("/api/announcements/{$groupNote}", ['title' => 'Mine'])->assertForbidden();
        $this->actingAs($bobUser, 'web')->getJson('/api/announcements')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $wide);
        $this->patchJson("/api/announcements/{$groupNote}", ['title' => 'x'])->assertNotFound();

        $types = fn (int $userId): array => UserNotification::query()->where('user_id', $userId)->pluck('type')->map->value->all();
        $this->assertSame(['announcement', 'announcement'], $types($aliceUser->id));
        $this->assertSame(['announcement'], $types($bobUser->id));
        $this->assertSame(['announcement'], $types($monaUser->id), 'The author is not notified of her own announcement.');
        $this->assertSame([], $types($admin->id));

        $this->actingAs($khaledUser, 'web')->patchJson("/api/announcements/{$wide}", ['is_pinned' => false])->assertForbidden();
        $this->actingAs($monaUser, 'web')->patchJson("/api/announcements/{$groupNote}", ['title' => 'Quiz moved again', 'is_pinned' => true])->assertOk()
            ->assertJsonPath('data.title', 'Quiz moved again')->assertJsonPath('data.is_pinned', true);
        $this->actingAs($admin, 'web')->deleteJson("/api/announcements/{$groupNote}")->assertNoContent();
        $this->assertNull(Announcement::query()->find($groupNote));
    }
}
