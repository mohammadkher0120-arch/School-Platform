<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name_ar', 'name_en', 'national_id', 'gender', 'birth_date', 'phone', 'email', 'hire_date', 'department_id', 'position_id', 'is_active'])]
class StaffMember extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'public.staff_members';

    protected $attributes = ['is_active' => true];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(StaffPosition::class, 'position_id');
    }

    protected function casts(): array
    {
        return [
            'user_id' => 'integer', 'department_id' => 'integer', 'position_id' => 'integer',
            'birth_date' => 'immutable_date', 'hire_date' => 'immutable_date', 'is_active' => 'boolean',
        ];
    }
}
