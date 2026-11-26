<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\RoleResource;
use App\Models\Role;
use Illuminate\Http\JsonResponse;

final class RoleController extends Controller
{
    public function index(): JsonResponse
    {
        return $this->respondCollection(Role::query()->with('permissions')->orderBy('name')->get(), RoleResource::class);
    }
}
