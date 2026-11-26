<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
final class UserFactory extends Factory
{
    protected $model = User::class;

    private static ?string $password = null;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => Str::lower(Str::random(10)).'.'.fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => self::$password ??= Hash::make('password-for-tests'),
            'is_active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    public function inactive(): self
    {
        return $this->state(['is_active' => false]);
    }

    /**
     * Attach one of the system roles. The roles come from institute:sync-permissions.
     */
    public function withRole(string $role): self
    {
        return $this->afterCreating(function (User $user) use ($role): void {
            $user->roles()->attach(Role::query()->where('name', $role)->firstOrFail());
        });
    }
}
