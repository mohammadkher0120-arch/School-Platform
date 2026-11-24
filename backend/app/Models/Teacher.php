<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name_ar', 'name_en', 'specialization', 'qualification', 'hire_date', 'gender', 'birth_date', 'national_id', 'is_active'])]
class Teacher extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'public.teachers';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TeacherClassAssignment::class, 'teacher_id');
    }

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'hire_date' => 'immutable_date',
            'birth_date' => 'immutable_date',
            'is_active' => 'boolean',
        ];
    }
}
