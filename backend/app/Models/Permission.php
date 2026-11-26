<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $name
 * @property string $group
 * @property string $display_name_ar
 * @property string|null $display_name_en
 */
class Permission extends Model
{
    protected $fillable = ['name', 'group', 'display_name_ar', 'display_name_en'];

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'permission_role', 'permission_id', 'role_id');
    }
}
