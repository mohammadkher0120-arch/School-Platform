<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name_ar', 'name_en', 'national_id', 'primary_phone', 'secondary_phone', 'email', 'occupation', 'address'])]
class Guardian extends Model
{
    use SoftDeletes;

    protected $table = 'public.guardians';

    public static function isValidIdentifier(mixed $id): bool
    {
        return is_string($id) && preg_match('/\A[1-9][0-9]{0,18}\z/', $id) === 1
            && (strlen($id) < 19 || strcmp($id, '9223372036854775807') <= 0);
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
