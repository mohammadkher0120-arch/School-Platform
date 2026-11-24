<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'start_date', 'end_date'])]
class AcademicYear extends Model
{
    use HasFactory;

    protected $table = 'public.academic_years';

    public function terms(): HasMany
    {
        return $this->hasMany(AcademicTerm::class, 'academic_year_id');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(ClassSection::class, 'academic_year_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class, 'academic_year_id');
    }

    protected function casts(): array
    {
        return [
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'is_current' => 'boolean',
            'is_locked' => 'boolean',
        ];
    }
}
