<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Users\UserAccountService;
use App\Support\Keyset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class UserController extends Controller
{
    public function __construct(private readonly UserAccountService $accounts) {}

    public function index(Request $request): JsonResponse
    {
        $filters = Keyset::parse($request, [
            'role' => array_keys((array) config('institute_rbac.roles')),
            'is_active' => ['true', 'false'],
            'search' => 'text',
        ]);

        return $this->respondPage($this->accounts->list($filters), UserResource::class);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $attributes = $request->validated();
        $roles = $attributes['roles'];
        unset($attributes['roles']);

        return $this->respond(new UserResource($this->accounts->create($attributes, $roles)), 201);
    }

    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        $updated = $this->accounts->update($request->user(), $user, $request->validated(), $request->session()->getId());

        return $this->respond(new UserResource($updated));
    }
}
