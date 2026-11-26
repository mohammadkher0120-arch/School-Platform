<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\GroupSessionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One meeting of a group on a given day.
 *
 * @property int $id
 * @property int $group_id
 * @property CarbonImmutable $session_date
 * @property string|null $topic
 * @property int $created_by
 */
class GroupSession extends Model
{
    /** @use HasFactory<GroupSessionFactory> */
    use HasFactory;

    protected $fillable = ['session_date', 'topic'];

    protected function casts(): array
    {
        return ['session_date' => 'immutable_date'];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function records(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class, 'session_id');
    }
}
