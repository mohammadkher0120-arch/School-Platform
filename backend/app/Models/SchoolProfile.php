<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'legal_name', 'email', 'phone', 'website', 'address', 'city', 'state_province', 'country_code', 'postal_code'])]
class SchoolProfile extends Model
{
    public const SINGLETON_ID = 1;

    protected $table = 'school_profile';

    public $incrementing = false;
}
