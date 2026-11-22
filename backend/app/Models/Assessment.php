<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['title', 'scheduled_date', 'maximum_score', 'category'])]
class Assessment extends Model
{
    protected $table = 'public.assessments';

    protected function casts(): array
    {
        return [
            'scheduled_date' => 'immutable_date',
            'maximum_score' => 'decimal:4',
        ];
    }
}
