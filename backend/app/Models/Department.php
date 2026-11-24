<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name_ar', 'name_en', 'is_active'])]
class Department extends Model
{
    use HasFactory;

    protected $table = 'public.departments';

    protected $attributes = ['is_active' => true];

    public function positions(): HasMany
    {
        return $this->hasMany(StaffPosition::class, 'department_id');
    }

    public function staff(): HasMany
    {
        return $this->hasMany(StaffMember::class, 'department_id');
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
