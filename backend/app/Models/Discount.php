<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name_ar', 'name_en', 'value', 'is_scholarship', 'is_active'])]
class Discount extends Model
{
    use HasFactory;

    protected $table = 'public.discounts';

    protected $attributes = ['is_scholarship' => false, 'is_active' => true];

    protected function casts(): array
    {
        return ['value' => 'decimal:2', 'is_scholarship' => 'boolean', 'is_active' => 'boolean'];
    }
}
