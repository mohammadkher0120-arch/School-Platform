<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Models\Permission;
use Illuminate\Http\JsonResponse;

class PermissionController extends Controller
{
    use RespondsWithJson;

    /**
     * The full permission catalog, so role editors can offer the available grants.
     */
    public function index(): JsonResponse
    {
        $permissions = Permission::query()->orderBy('group')->orderBy('name')
            ->get(['name', 'group', 'display_name_ar', 'display_name_en']);

        return $this->respond($permissions->map(static fn (Permission $permission): array => [
            'name' => $permission->name,
            'group' => $permission->group,
            'display_name_ar' => $permission->display_name_ar,
            'display_name_en' => $permission->display_name_en,
        ])->all());
    }
}
