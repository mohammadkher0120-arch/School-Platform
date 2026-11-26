<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * One of the three system roles defined in config/institute_rbac.php.
 *
 * @property int $id
 * @property string $name
 * @property string $display_name_ar
 * @property string|null $display_name_en
 * @property bool $is_system
 */
class Role extends Model
{
    use HasFactory;

    public const ADMIN = 'institute_admin';

    public const TEACHER = 'teacher';

    public const STUDENT = 'student';

    protected $fillable = ['name', 'display_name_ar', 'display_name_en', 'is_system'];

    protected function casts(): array
    {
        return ['is_system' => 'boolean'];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'role_user', 'role_id', 'user_id');
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'permission_role', 'role_id', 'permission_id');
    }
}
