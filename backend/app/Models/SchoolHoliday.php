<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['name_ar', 'name_en', 'holiday_type', 'start_date', 'end_date'])]
class SchoolHoliday extends Model
{
    use HasFactory;

    public const TYPES = ['holiday', 'break', 'non_instructional'];

    protected $table = 'public.school_holidays';

    protected $attributes = ['holiday_type' => 'holiday'];

    public function year(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    protected function casts(): array
    {
        return ['academic_year_id' => 'integer', 'start_date' => 'immutable_date', 'end_date' => 'immutable_date'];
    }
}
