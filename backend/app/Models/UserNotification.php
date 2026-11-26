<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\NotificationType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An in-app notification of one user.
 *
 * @property int $id
 * @property int $user_id
 * @property NotificationType $type
 * @property string $title
 * @property string $body
 * @property array<string, mixed> $data
 * @property CarbonImmutable|null $read_at
 */
class UserNotification extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'notifications';

    protected function casts(): array
    {
        return [
            'type' => NotificationType::class,
            'data' => 'array',
            'read_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
