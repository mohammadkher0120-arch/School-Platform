<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * A login account. What it may do comes from its roles; whose data it may see comes from the teacher or student
 * profile linked to it.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property bool $is_active
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected $attributes = ['is_active' => true];

    /** @var list<string>|null */
    private ?array $permissionNames = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user', 'user_id', 'role_id');
    }

    public function teacher(): HasOne
    {
        return $this->hasOne(Teacher::class, 'user_id');
    }

    public function student(): HasOne
    {
        return $this->hasOne(Student::class, 'user_id');
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissionNames(), true);
    }

    public function hasRole(string $role): bool
    {
        return $this->roles()->where('roles.name', $role)->exists();
    }

    /**
     * The names of every permission granted through the user's roles, sorted. Read once per model instance.
     *
     * @return list<string>
     */
    public function permissionNames(): array
    {
        return $this->permissionNames ??= Permission::query()
            ->whereHas('roles.users', fn ($query) => $query->where('users.id', $this->getKey()))
            ->orderBy('name')
            ->pluck('name')
            ->all();
    }

    /**
     * Drop the memoized permissions after the user's roles change.
     */
    public function forgetPermissions(): void
    {
        $this->permissionNames = null;
    }
}
