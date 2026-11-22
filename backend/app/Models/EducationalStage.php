<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name_ar', 'name_en', 'display_order', 'is_active'])]
class EducationalStage extends Model
{
    public const CODES = ['primary', 'middle', 'secondary'];

    protected $table = 'public.educational_stages';

    protected function casts(): array
    {
        return [
            'display_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
