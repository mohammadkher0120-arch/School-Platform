<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name_ar', 'name_en', 'term_order', 'start_date', 'end_date'])]
class AcademicTerm extends Model
{
    use HasFactory;

    protected $table = 'public.academic_terms';

    public function year(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function periods(): HasMany
    {
        return $this->hasMany(SchoolPeriod::class, 'academic_term_id');
    }

    public function timetableEntries(): HasMany
    {
        return $this->hasMany(WeeklyTimetableEntry::class, 'academic_term_id');
    }

    protected function casts(): array
    {
        return [
            'academic_year_id' => 'integer',
            'term_order' => 'integer',
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'is_current' => 'boolean',
            'is_locked' => 'boolean',
        ];
    }
}
