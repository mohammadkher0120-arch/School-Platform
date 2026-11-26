<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\GroupMaterial;
use App\Models\User;
use Illuminate\Auth\Access\Response;

final class GroupMaterialPolicy
{
    public function __construct(private readonly GroupPolicy $groups) {}

    public function update(User $user, GroupMaterial $material): Response
    {
        return $this->groups->manageMaterials($user, $material->group);
    }

    public function delete(User $user, GroupMaterial $material): Response
    {
        return $this->groups->manageMaterials($user, $material->group);
    }

    /**
     * Members download published materials; the people who run the group also reach scheduled ones.
     */
    public function download(User $user, GroupMaterial $material): Response
    {
        $access = $this->groups->viewMaterials($user, $material->group);
        if ($access->denied() || $material->isPublished() || $this->groups->manageMaterials($user, $material->group)->allowed()) {
            return $access;
        }

        return Response::denyAsNotFound();
    }
}
