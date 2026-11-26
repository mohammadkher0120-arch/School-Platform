<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Chat\MarkReadRequest;
use App\Http\Requests\Chat\OpenDirectConversationRequest;
use App\Http\Requests\Chat\SendMessageRequest;
use App\Http\Resources\ConversationResource;
use App\Http\Resources\MessageResource;
use App\Http\Resources\UserResource;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Chat\ChatService;
use App\Support\Keyset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

final class ConversationController extends Controller
{
    public function __construct(private readonly ChatService $chat) {}

    public function index(Request $request): JsonResponse
    {
        return $this->respondCollection($this->chat->inbox($request->user()), ConversationResource::class);
    }

    /** Whom the caller may message directly, filtered by `search`. */
    public function contacts(Request $request): JsonResponse
    {
        $filters = Keyset::parse($request, ['search' => 'text']);
        if ($filters['after_id'] !== null) {
            throw ValidationException::withMessages(['after_id' => 'This list is not paginated; narrow it with search.']);
        }

        return $this->respondCollection($this->chat->contacts($request->user(), $filters['search']), UserResource::class);
    }

    public function openDirect(OpenDirectConversationRequest $request): JsonResponse
    {
        [$conversation, $created] = $this->chat->openDirect($request->user(), User::query()->findOrFail($request->validated('user_id')));
        $entry = collect($this->chat->inbox($request->user()))->first(fn ($line): bool => $line->conversation->id === $conversation->id);

        return $this->respond(new ConversationResource($entry), $created ? 201 : 200);
    }

    public function messages(Request $request, Conversation $conversation): JsonResponse
    {
        $cursor = Keyset::parse($request, ['before_id' => 'id']);
        if ($cursor['after_id'] !== null && $cursor['before_id'] !== null) {
            throw ValidationException::withMessages(['before_id' => 'Use before_id or after_id, not both.']);
        }
        $page = $this->chat->messages($conversation, $cursor);

        return $this->respond(
            MessageResource::collection($page['messages'])->resolve($request),
            200,
            ['next_before_id' => $page['next_before_id'], 'next_after_id' => $page['next_after_id']],
        );
    }

    public function send(SendMessageRequest $request, Conversation $conversation): JsonResponse
    {
        $message = $this->chat->send($conversation, $request->user(), $request->validated('body'));

        return $this->respond(new MessageResource($message->load('sender:id,name')), 201);
    }

    public function read(MarkReadRequest $request, Conversation $conversation): JsonResponse
    {
        $last = $this->chat->markRead($conversation, $request->user(), $request->validated('message_id'));

        return $this->respond(['conversation_id' => $conversation->id, 'last_read_message_id' => $last]);
    }

    public function destroyMessage(Message $message): Response
    {
        $this->chat->delete($message);

        return response()->noContent();
    }
}
