<?php

declare(strict_types=1);

namespace Tests\Feature\Chat;

use App\Models\Conversation;
use App\Models\Course;
use App\Models\Message;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\InteractsWithInstitute;
use Tests\TestCase;

final class ChatTest extends TestCase
{
    use DatabaseTransactions, InteractsWithInstitute;

    public function test_the_group_room_follows_the_group_and_its_enrollments(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [$newTeacherUser, $newTeacher] = $this->teacherAccount();
        [$studentUser, $student] = $this->studentAccount();
        $admin = $this->admin();

        $groupId = $this->actingAs($admin, 'web')->postJson('/api/groups', [
            'course_id' => Course::factory()->create()->id, 'teacher_id' => $teacher->id, 'name' => 'Room test', 'capacity' => 5,
            'start_date' => now()->toDateString(), 'end_date' => now()->addMonth()->toDateString(), 'schedule_days' => ['sun'],
            'start_time' => '10:00', 'end_time' => '11:00',
        ])->assertCreated()->json('data.id');
        $room = Conversation::query()->where('group_id', $groupId)->firstOrFail();
        $this->assertSame([$teacherUser->id], $room->participants()->pluck('user_id')->all());
        $this->getJson("/api/groups/{$groupId}")->assertOk()->assertJsonPath('data.conversation_id', $room->id);

        $enrollment = $this->postJson("/api/groups/{$groupId}/enrollments", ['student_id' => $student->id])->assertCreated()->json('data.id');
        $this->assertTrue($room->participants()->where('user_id', $studentUser->id)->exists());

        $this->patchJson("/api/groups/{$groupId}", ['teacher_id' => $newTeacher->id])->assertOk();
        $this->assertFalse($room->participants()->where('user_id', $teacherUser->id)->exists());
        $this->assertTrue($room->participants()->where('user_id', $newTeacherUser->id)->exists());

        $this->patchJson("/api/enrollments/{$enrollment}", ['status' => 'withdrawn'])->assertOk();
        $this->assertFalse($room->participants()->where('user_id', $studentUser->id)->exists());
        $this->actingAs($studentUser, 'web')->getJson("/api/conversations/{$room->id}/messages")->assertNotFound();
    }

    public function test_messages_unread_counts_and_paging(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [$studentUser, $student] = $this->studentAccount();
        $group = $this->groupOf($teacher);
        $room = Conversation::query()->create(['type' => 'group', 'group_id' => $group->id]);
        $room->participants()->createMany([['user_id' => $teacherUser->id], ['user_id' => $studentUser->id]]);

        $first = $this->actingAs($studentUser, 'web')->postJson("/api/conversations/{$room->id}/messages", ['body' => '  Hello teacher  '])
            ->assertCreated()->assertJsonPath('data.body', 'Hello teacher')->assertJsonPath('data.sender.id', $studentUser->id)->json('data.id');
        $this->postJson("/api/conversations/{$room->id}/messages", ['body' => '   '])->assertUnprocessable();

        $inbox = $this->actingAs($teacherUser, 'web')->getJson('/api/conversations')->assertOk()->json('data');
        $line = collect($inbox)->firstWhere('id', $room->id);
        $this->assertSame(1, $line['unread_count']);
        $this->assertSame($group->name, $line['title']);
        $this->assertSame($first, $line['last_message']['id']);

        $this->postJson("/api/conversations/{$room->id}/read", [])->assertOk()->assertJsonPath('data.last_read_message_id', $first);
        $this->assertSame(0, collect($this->getJson('/api/conversations')->json('data'))->firstWhere('id', $room->id)['unread_count']);

        foreach (range(1, 55) as $n) {
            Message::query()->create(['conversation_id' => $room->id, 'sender_id' => $teacherUser->id, 'body' => "Message {$n}"]);
        }
        $latest = $this->getJson("/api/conversations/{$room->id}/messages")->assertOk();
        $this->assertCount(50, $latest->json('data'));
        $this->assertSame('Message 55', $latest->json('data.49.body'));
        $older = $this->getJson("/api/conversations/{$room->id}/messages?before_id=".$latest->json('meta.next_before_id'))->assertOk();
        $this->assertCount(6, $older->json('data'));
        $this->assertNull($older->json('meta.next_before_id'));
        $newer = $this->getJson("/api/conversations/{$room->id}/messages?after_id=".$latest->json('data.48.id'))->assertOk();
        $this->assertSame(['Message 55'], array_column($newer->json('data'), 'body'));
        $this->getJson("/api/conversations/{$room->id}/messages?after_id=1&before_id=2")->assertUnprocessable();
    }

    public function test_direct_conversations_follow_the_pairing_rules(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [$otherTeacherUser] = $this->teacherAccount();
        [$aliceUser, $alice] = $this->studentAccount();
        [$bobUser, $bob] = $this->studentAccount();
        $admin = $this->admin();
        $group = $this->groupOf($teacher);
        $this->enroll($alice, $group);
        $this->enroll($bob, $group);

        $id = $this->actingAs($teacherUser, 'web')->postJson('/api/conversations/direct', ['user_id' => $aliceUser->id])
            ->assertCreated()->assertJsonPath('data.type', 'direct')->assertJsonPath('data.counterpart.id', $aliceUser->id)->json('data.id');
        $this->actingAs($aliceUser, 'web')->postJson('/api/conversations/direct', ['user_id' => $teacherUser->id])
            ->assertOk()->assertJsonPath('data.id', $id);

        $this->postJson('/api/conversations/direct', ['user_id' => $bobUser->id])
            ->assertForbidden()->assertJsonPath('error_code', 'direct_chat_not_allowed');
        $this->postJson('/api/conversations/direct', ['user_id' => $otherTeacherUser->id])->assertForbidden();
        $this->postJson('/api/conversations/direct', ['user_id' => $aliceUser->id])->assertForbidden();
        $this->postJson('/api/conversations/direct', ['user_id' => $admin->id])->assertCreated();
        $this->actingAs($teacherUser, 'web')->postJson('/api/conversations/direct', ['user_id' => $otherTeacherUser->id])->assertForbidden();
        $this->actingAs($admin, 'web')->postJson('/api/conversations/direct', ['user_id' => $bobUser->id])->assertCreated();

        $this->actingAs($bobUser, 'web')->getJson("/api/conversations/{$id}/messages")->assertNotFound();
        $this->postJson("/api/conversations/{$id}/messages", ['body' => 'Hi'])->assertNotFound();
    }

    public function test_contacts_follow_the_pairing_rules(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [$otherTeacherUser] = $this->teacherAccount();
        [$aliceUser, $alice] = $this->studentAccount();
        [$bobUser, $bob] = $this->studentAccount();
        [$outsiderUser] = $this->studentAccount();
        $admin = $this->admin();
        $group = $this->groupOf($teacher);
        $this->enroll($alice, $group);
        $this->enroll($bob, $group);

        $ids = fn (string $uri): array => array_column($this->getJson($uri)->assertOk()->json('data'), 'id');

        $this->actingAs($aliceUser, 'web');
        $studentContacts = $ids('/api/conversations/contacts');
        $this->assertContains($teacherUser->id, $studentContacts);
        $this->assertContains($admin->id, $studentContacts);
        $this->assertNotContains($bobUser->id, $studentContacts);
        $this->assertNotContains($otherTeacherUser->id, $studentContacts);

        $this->actingAs($teacherUser, 'web');
        $teacherContacts = $ids('/api/conversations/contacts');
        $this->assertContains($aliceUser->id, $teacherContacts);
        $this->assertContains($bobUser->id, $teacherContacts);
        $this->assertNotContains($outsiderUser->id, $teacherContacts);
        $this->assertNotContains($otherTeacherUser->id, $teacherContacts);

        $this->actingAs($admin, 'web');
        $this->assertContains($outsiderUser->id, $ids('/api/conversations/contacts?search='.urlencode(strtolower($outsiderUser->name))));
        $this->getJson('/api/conversations/contacts?after_id=5')->assertUnprocessable();
    }

    public function test_a_direct_conversation_closes_when_the_student_leaves_the_group(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [$studentUser, $student] = $this->studentAccount();
        $enrollment = $this->enroll($student, $this->groupOf($teacher));
        $id = $this->actingAs($teacherUser, 'web')->postJson('/api/conversations/direct', ['user_id' => $studentUser->id])->assertCreated()->json('data.id');
        $this->postJson("/api/conversations/{$id}/messages", ['body' => 'Before'])->assertCreated();

        $enrollment->forceFill(['status' => 'withdrawn', 'withdrawn_at' => now()->toDateString()])->save();

        $this->postJson("/api/conversations/{$id}/messages", ['body' => 'After'])->assertForbidden()->assertJsonPath('error_code', 'direct_chat_not_allowed');
        $this->getJson("/api/conversations/{$id}/messages")->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_moderation_and_deletion_rights(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [$aliceUser, $alice] = $this->studentAccount();
        [$bobUser, $bob] = $this->studentAccount();
        $admin = $this->admin();
        $group = $this->groupOf($teacher);
        $room = Conversation::query()->create(['type' => 'group', 'group_id' => $group->id]);
        $room->participants()->createMany([['user_id' => $teacherUser->id], ['user_id' => $aliceUser->id], ['user_id' => $bobUser->id]]);
        $alices = Message::query()->create(['conversation_id' => $room->id, 'sender_id' => $aliceUser->id, 'body' => 'Alice speaks']);
        $bobs = Message::query()->create(['conversation_id' => $room->id, 'sender_id' => $bobUser->id, 'body' => 'Bob speaks']);

        $this->actingAs($bobUser, 'web')->deleteJson("/api/messages/{$alices->id}")->assertForbidden();
        $this->deleteJson("/api/messages/{$bobs->id}")->assertNoContent();
        $this->actingAs($teacherUser, 'web')->deleteJson("/api/messages/{$alices->id}")->assertNoContent();

        $messages = $this->actingAs($admin, 'web')->getJson("/api/conversations/{$room->id}/messages")->assertOk()->json('data');
        $this->assertSame([null, null], array_column($messages, 'body'));
        $this->assertSame([true, true], array_column($messages, 'is_deleted'));
        $this->postJson("/api/conversations/{$room->id}/messages", ['body' => 'Moderator note'])->assertCreated();
        $this->assertTrue($room->participants()->where('user_id', $admin->id)->exists());
    }

    public function test_sending_is_rate_limited(): void
    {
        config(['institute.chat.messages_per_minute' => 2]);
        [$teacherUser, $teacher] = $this->teacherAccount();
        $room = Conversation::query()->create(['type' => 'group', 'group_id' => $this->groupOf($teacher)->id]);
        $room->participants()->create(['user_id' => $teacherUser->id]);
        $this->actingAs($teacherUser, 'web');

        $this->postJson("/api/conversations/{$room->id}/messages", ['body' => 'one'])->assertCreated();
        $this->postJson("/api/conversations/{$room->id}/messages", ['body' => 'two'])->assertCreated();
        $this->postJson("/api/conversations/{$room->id}/messages", ['body' => 'three'])->assertStatus(429)->assertJsonPath('error_code', 'too_many_requests');
    }
}
