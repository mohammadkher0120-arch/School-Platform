<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'name', 'code', 'legal_name', 'establishment_year', 'email', 'phone', 'website', 'address', 'city', 'state_province',
    'country_code', 'postal_code', 'timezone', 'currency_code', 'locale', 'tax_number', 'license_number', 'is_active',
])]
class SchoolProfile extends Model
{
    use HasFactory;

    public const SINGLETON_ID = 1;

    protected $table = 'school_profile';

    public $incrementing = false;

    protected function casts(): array
    {
        return ['establishment_year' => 'integer', 'is_active' => 'boolean'];
    }
}
