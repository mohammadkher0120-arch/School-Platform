<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name_ar', 'name_en', 'national_id', 'birth_place', 'nationality', 'gender', 'birth_date', 'admission_date', 'status'])]
class Student extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const STATUSES = ['active', 'graduated', 'transferred_out', 'withdrawn', 'suspended'];

    protected $table = 'public.students';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class, 'student_id');
    }

    public function sectionTransfers(): HasMany
    {
        return $this->hasMany(StudentSectionTransfer::class, 'student_id');
    }

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'guardian_student', 'student_id', 'guardian_id')
            ->withPivot(Guardian::LINK_COLUMNS)->withTimestamps();
    }

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'birth_date' => 'immutable_date',
            'admission_date' => 'immutable_date',
        ];
    }
}
