<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name_ar', 'name_en', 'is_active'])]
class Subject extends Model
{
    protected $table = 'public.subjects';

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
