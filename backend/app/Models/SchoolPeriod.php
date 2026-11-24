<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchoolPeriod extends Model
{
    use HasFactory;

    protected $table = 'public.school_periods';

    public function year(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class, 'academic_term_id');
    }

    public function timetableEntries(): HasMany
    {
        return $this->hasMany(WeeklyTimetableEntry::class, 'school_period_id');
    }

    protected function casts(): array
    {
        return [
            'academic_year_id' => 'integer',
            'academic_term_id' => 'integer',
            'period_number' => 'integer',
        ];
    }
}
