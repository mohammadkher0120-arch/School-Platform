<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The single profile row of the institute.
 *
 * @property int $id
 * @property string $name
 * @property string|null $logo_path
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $address
 * @property string $currency_code
 */
class InstituteProfile extends Model
{
    public const SINGLETON_ID = 1;

    protected $table = 'institute_profile';

    public $incrementing = false;

    protected $fillable = ['name', 'phone', 'email', 'address', 'currency_code'];

    protected $attributes = ['currency_code' => 'USD'];
}
