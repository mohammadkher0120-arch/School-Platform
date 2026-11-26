<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\NotificationResource;
use App\Models\UserNotification;
use App\Services\Notifications\NotificationService;
use App\Support\Keyset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class NotificationController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function index(Request $request): JsonResponse
    {
        $page = Keyset::page(
            $this->notifications->list($request->user(), Keyset::parse($request, ['unread' => ['true', 'false']])),
            static fn ($notification): array => (new NotificationResource($notification))->resolve(),
        );

        return $this->respond($page['data'], 200, $page['meta'] + ['unread_count' => $this->notifications->unreadCount($request->user())]);
    }

    public function read(UserNotification $notification): JsonResponse
    {
        return $this->respond(new NotificationResource($this->notifications->markRead($notification)));
    }

    public function readAll(Request $request): JsonResponse
    {
        return $this->respond(['marked' => $this->notifications->markAllRead($request->user())]);
    }
}
