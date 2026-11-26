<?php

declare(strict_types=1);

namespace App\Services\Chat;

use App\Enums\ConversationType;
use App\Enums\EnrollmentStatus;
use App\Exceptions\DirectConversationForbiddenException;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Enrollment;
use App\Models\Group;
use App\Models\Message;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Access\AccessScope;
use App\Support\Keyset;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Group rooms follow their group: the room is created with the group, its teacher and its actively enrolled students
 * are the participants. Direct conversations are limited to a teacher and a student of one of their active groups, or
 * anyone and the administration (chat.moderate). Two students can never talk directly.
 */
final class ChatService
{
    public function __construct(private readonly AccessScope $scope) {}

    public function openGroupConversation(Group $group): Conversation
    {
        $conversation = Conversation::query()->create(['type' => ConversationType::Group, 'group_id' => $group->id]);
        $teacherUserId = Teacher::query()->whereKey($group->teacher_id)->value('user_id');
        if ($teacherUserId !== null) {
            $this->join($conversation, (int) $teacherUserId);
        }

        return $conversation;
    }

    /**
     * Move the group room from the previous teacher's account to the new teacher's.
     */
    public function replaceGroupTeacher(Group $group, int $previousTeacherId): void
    {
        $conversation = $this->groupConversation($group->id);
        if ($conversation === null) {
            return;
        }
        $previous = Teacher::withTrashed()->whereKey($previousTeacherId)->value('user_id');
        if ($previous !== null) {
            $this->leave($conversation, (int) $previous);
        }
        $current = Teacher::query()->whereKey($group->teacher_id)->value('user_id');
        if ($current !== null) {
            $this->join($conversation, (int) $current);
        }
    }

    public function groupConversation(int $groupId): ?Conversation
    {
        return Conversation::query()->where('group_id', $groupId)->first();
    }

    public function join(Conversation $conversation, int $userId): void
    {
        ConversationParticipant::query()->insertOrIgnore(['conversation_id' => $conversation->id, 'user_id' => $userId]);
    }

    public function leave(Conversation $conversation, int $userId): void
    {
        ConversationParticipant::query()->where('conversation_id', $conversation->id)->where('user_id', $userId)->delete();
    }

    public function isParticipant(Conversation $conversation, User $user): bool
    {
        return $conversation->participants()->where('user_id', $user->id)->exists();
    }

    /**
     * The user's conversations, most recently active first, each with its last message and unread count.
     *
     * @return list<InboxEntry>
     */
    public function inbox(User $user): array
    {
        $conversations = Conversation::query()
            ->whereHas('participants', fn (Builder $q) => $q->where('user_id', $user->id))
            ->with('group:id,name')
            ->addSelect(['last_message_id' => Message::query()->select('id')
                ->whereColumn('conversation_id', 'conversations.id')->orderByDesc('id')->limit(1)])
            ->withCount(['messages as unread_count' => fn (Builder $q) => $q
                ->whereNull('deleted_at')
                ->where('sender_id', '<>', $user->id)
                ->whereRaw('messages.id > COALESCE((SELECT cp.last_read_message_id FROM conversation_participants cp WHERE cp.conversation_id = messages.conversation_id AND cp.user_id = ?), 0)', [$user->id])])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get();

        $lastMessages = Message::query()->with('sender:id,name')->whereIn('id', $conversations->pluck('last_message_id')->filter()->all())->get()->keyBy('id');
        $counterparts = ConversationParticipant::query()->with('user:id,name')
            ->whereIn('conversation_id', $conversations->where('type', ConversationType::Direct)->pluck('id')->all())
            ->where('user_id', '<>', $user->id)
            ->get()
            ->keyBy('conversation_id');

        return $conversations->map(function (Conversation $conversation) use ($lastMessages, $counterparts): InboxEntry {
            $counterpart = $counterparts->get($conversation->id)?->user;

            return new InboxEntry(
                $conversation,
                $conversation->type === ConversationType::Group ? (string) $conversation->group?->name : (string) $counterpart?->name,
                $counterpart,
                $lastMessages->get((int) $conversation->getAttribute('last_message_id')),
                (int) $conversation->getAttribute('unread_count'),
            );
        })->values()->all();
    }

    /**
     * Return the direct conversation between the two accounts, creating it when allowed and missing.
     *
     * @return array{0: Conversation, 1: bool} the conversation and whether it was created now
     */
    public function openDirect(User $actor, User $target): array
    {
        if (! $this->mayTalkDirectly($actor, $target)) {
            throw new DirectConversationForbiddenException(['user_id' => $actor->id, 'target_user_id' => $target->id]);
        }

        return DB::transaction(function () use ($actor, $target): array {
            // One conversation per pair, even when both people open it at the same moment.
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['direct:'.min($actor->id, $target->id).':'.max($actor->id, $target->id)]);
            $existing = Conversation::query()
                ->where('type', ConversationType::Direct->value)
                ->whereHas('participants', fn (Builder $q) => $q->where('user_id', $actor->id))
                ->whereHas('participants', fn (Builder $q) => $q->where('user_id', $target->id))
                ->first();
            if ($existing !== null) {
                return [$existing, false];
            }
            $conversation = Conversation::query()->create(['type' => ConversationType::Direct]);
            $this->join($conversation, $actor->id);
            $this->join($conversation, $target->id);

            return [$conversation, true];
        });
    }

    /**
     * The people the account may message directly, by name: for a moderator every active chat user; for a teacher the
     * students of their active groups; for a student the teachers of their active groups; and for everyone the
     * moderators (the administration). At most 50, filtered by name or email.
     *
     * @return Collection<int, User>
     */
    public function contacts(User $user, ?string $search): Collection
    {
        $query = User::query()
            ->where('is_active', true)
            ->whereKeyNot($user->id)
            ->whereHas('roles.permissions', fn (Builder $q) => $q->where('permissions.name', 'chat.use'))
            ->with('roles:id,name')
            ->when($search !== null, fn (Builder $q) => $q->where(fn (Builder $match) => $match
                ->whereRaw('lower(name) like ?', [Keyset::contains($search)])
                ->orWhereRaw('lower(email) like ?', [Keyset::contains($search)])));

        if (! $user->hasPermission('chat.moderate')) {
            $teacherId = $this->scope->teacherId($user);
            $studentId = $this->scope->studentId($user);
            $query->where(function (Builder $allowed) use ($teacherId, $studentId): void {
                $allowed->whereHas('roles.permissions', fn (Builder $q) => $q->where('permissions.name', 'chat.moderate'));
                if ($teacherId !== null) {
                    $allowed->orWhereHas('student.enrollments', fn (Builder $q) => $q
                        ->where('status', EnrollmentStatus::Active->value)
                        ->whereHas('group', fn (Builder $g) => $g->where('teacher_id', $teacherId)));
                }
                if ($studentId !== null) {
                    $allowed->orWhereHas('teacher', fn (Builder $teachers) => $teachers
                        ->where('is_active', true)
                        ->whereHas('groups.enrollments', fn (Builder $q) => $q
                            ->where('student_id', $studentId)
                            ->where('status', EnrollmentStatus::Active->value)));
                }
            });
        }

        return $query->orderBy('name')->orderBy('id')->limit(Keyset::PAGE_SIZE)->get();
    }

    /**
     * Whether two accounts may hold a direct conversation now.
     */
    public function mayTalkDirectly(User $actor, User $target): bool
    {
        if ($actor->id === $target->id || ! $target->is_active || ! $target->hasPermission('chat.use')) {
            return false;
        }
        if ($actor->hasPermission('chat.moderate') || $target->hasPermission('chat.moderate')) {
            return true;
        }

        return $this->teachesStudent($actor, $target) || $this->teachesStudent($target, $actor);
    }

    /**
     * One page of messages in chronological order: the latest ones, those before before_id (older history), or those
     * after after_id (polling for new ones).
     *
     * @param  array{after_id: int|null, before_id: string|null}  $cursor
     * @return array{messages: Collection<int, Message>, next_before_id: int|null, next_after_id: int|null}
     */
    public function messages(Conversation $conversation, array $cursor): array
    {
        $query = $conversation->messages()->with('sender:id,name');
        if ($cursor['after_id'] !== null) {
            $page = $query->where('id', '>', $cursor['after_id'])->orderBy('id')->limit(Keyset::PAGE_SIZE + 1)->get();
            $more = $page->count() > Keyset::PAGE_SIZE;
            $page = $page->take(Keyset::PAGE_SIZE)->values();

            return ['messages' => $page, 'next_before_id' => null, 'next_after_id' => $more ? (int) $page->last()->id : null];
        }

        $page = $query->when($cursor['before_id'] !== null, fn ($q) => $q->where('id', '<', (int) $cursor['before_id']))
            ->orderByDesc('id')->limit(Keyset::PAGE_SIZE + 1)->get();
        $more = $page->count() > Keyset::PAGE_SIZE;
        $page = $page->take(Keyset::PAGE_SIZE)->reverse()->values();

        return ['messages' => $page, 'next_before_id' => $more ? (int) $page->first()->id : null, 'next_after_id' => null];
    }

    public function send(Conversation $conversation, User $sender, string $body): Message
    {
        if ($conversation->type === ConversationType::Direct) {
            $counterpart = $conversation->participants()->where('user_id', '<>', $sender->id)->with('user')->first()?->user;
            // The pairing rule holds for every message, not only when the conversation opened.
            if ($counterpart === null || ! $this->mayTalkDirectly($sender, $counterpart)) {
                throw new DirectConversationForbiddenException(['conversation_id' => $conversation->id, 'user_id' => $sender->id]);
            }
        }

        return DB::transaction(function () use ($conversation, $sender, $body): Message {
            $this->join($conversation, $sender->id);
            $message = Message::query()->create(['conversation_id' => $conversation->id, 'sender_id' => $sender->id, 'body' => $body]);
            $conversation->touch();
            ConversationParticipant::query()->where('conversation_id', $conversation->id)->where('user_id', $sender->id)
                ->update(['last_read_message_id' => $message->id]);

            return $message;
        });
    }

    /**
     * Move the read marker forward to the given message, or to the latest one. It never moves back.
     */
    public function markRead(Conversation $conversation, User $user, ?int $messageId): ?int
    {
        $target = $messageId ?? $conversation->messages()->max('id');
        if ($target === null) {
            return null;
        }
        $this->join($conversation, $user->id);
        ConversationParticipant::query()
            ->where('conversation_id', $conversation->id)
            ->where('user_id', $user->id)
            ->where(fn ($q) => $q->whereNull('last_read_message_id')->orWhere('last_read_message_id', '<', $target))
            ->update(['last_read_message_id' => $target]);

        return (int) ConversationParticipant::query()->where('conversation_id', $conversation->id)->where('user_id', $user->id)->value('last_read_message_id');
    }

    public function delete(Message $message): void
    {
        if ($message->deleted_at === null) {
            $message->deleted_at = CarbonImmutable::now();
            $message->save();
        }
    }

    private function teachesStudent(User $teacherUser, User $studentUser): bool
    {
        $teacherId = $this->scope->teacherId($teacherUser);
        $studentId = $this->scope->studentId($studentUser);

        return $teacherId !== null && $studentId !== null && Enrollment::query()
            ->where('student_id', $studentId)
            ->where('status', EnrollmentStatus::Active->value)
            ->whereHas('group', fn (Builder $q) => $q->where('teacher_id', $teacherId))
            ->exists();
    }
}
