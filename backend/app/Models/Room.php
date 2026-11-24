<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name_ar', 'name_en', 'room_type', 'capacity', 'is_active'])]
class Room extends Model
{
    use HasFactory;

    public const TYPES = ['classroom', 'laboratory', 'library', 'gym', 'hall', 'other'];

    protected $table = 'public.rooms';

    protected $attributes = ['room_type' => 'classroom', 'is_active' => true];

    public function sections(): HasMany
    {
        return $this->hasMany(ClassSection::class, 'room_id');
    }

    public function timetableEntries(): HasMany
    {
        return $this->hasMany(WeeklyTimetableEntry::class, 'room_id');
    }

    protected function casts(): array
    {
        return ['capacity' => 'integer', 'is_active' => 'boolean'];
    }
}
