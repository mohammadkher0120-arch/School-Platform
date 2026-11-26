<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Groups\StoreGroupRequest;
use App\Http\Requests\Groups\UpdateGroupRequest;
use App\Http\Resources\GroupResource;
use App\Models\Group;
use App\Services\Groups\GroupService;
use App\Support\Keyset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class GroupController extends Controller
{
    public function __construct(private readonly GroupService $groups) {}

    public function index(Request $request): JsonResponse
    {
        $filters = Keyset::parse($request, [
            'course_id' => 'id',
            'teacher_id' => 'id',
            'status' => ['planned', 'active', 'completed', 'cancelled'],
            'search' => 'text',
        ]);

        return $this->respondPage($this->groups->list($request->user(), $filters), GroupResource::class);
    }

    public function store(StoreGroupRequest $request): JsonResponse
    {
        return $this->respond(new GroupResource($this->groups->create($request->validated())->load(GroupService::RELATIONS)), 201);
    }

    public function show(Group $group): JsonResponse
    {
        return $this->respond(new GroupResource($group->load([...GroupService::RELATIONS, 'conversation:id,group_id'])->loadCount('activeEnrollments')));
    }

    public function update(UpdateGroupRequest $request, Group $group): JsonResponse
    {
        $updated = $this->groups->update($group, $request->validated());

        return $this->respond(new GroupResource($updated->load(GroupService::RELATIONS)->loadCount('activeEnrollments')));
    }

    public function destroy(Group $group): Response
    {
        $this->groups->delete($group);

        return response()->noContent();
    }
}
