<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name_ar', 'name_en', 'department_id', 'is_active'])]
class StaffPosition extends Model
{
    use HasFactory;

    protected $table = 'public.staff_positions';

    protected $attributes = ['is_active' => true];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function staff(): HasMany
    {
        return $this->hasMany(StaffMember::class, 'position_id');
    }

    protected function casts(): array
    {
        return ['department_id' => 'integer', 'is_active' => 'boolean'];
    }
}
