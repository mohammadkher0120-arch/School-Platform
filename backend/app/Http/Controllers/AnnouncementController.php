<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Announcements\StoreAnnouncementRequest;
use App\Http\Requests\Announcements\UpdateAnnouncementRequest;
use App\Http\Resources\AnnouncementResource;
use App\Models\Announcement;
use App\Services\Announcements\AnnouncementService;
use App\Support\Keyset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class AnnouncementController extends Controller
{
    public function __construct(private readonly AnnouncementService $announcements) {}

    public function index(Request $request): JsonResponse
    {
        $filters = Keyset::parse($request, ['group_id' => 'id']);

        return $this->respondPage($this->announcements->list($request->user(), $filters), AnnouncementResource::class);
    }

    public function store(StoreAnnouncementRequest $request): JsonResponse
    {
        return $this->respond(new AnnouncementResource($this->announcements->create($request->user(), $request->validated())), 201);
    }

    public function update(UpdateAnnouncementRequest $request, Announcement $announcement): JsonResponse
    {
        return $this->respond(new AnnouncementResource($this->announcements->update($announcement, $request->validated())));
    }

    public function destroy(Announcement $announcement): Response
    {
        $this->announcements->delete($announcement);

        return response()->noContent();
    }
}
