<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name_ar', 'name_en', 'national_id', 'primary_phone', 'secondary_phone', 'email', 'occupation', 'address', 'is_active'])]
class Guardian extends Model
{
    use HasFactory;
    use Notifiable, SoftDeletes;

    public const RELATIONSHIP_TYPES = ['father', 'mother', 'legal_guardian', 'brother', 'sister', 'uncle', 'aunt', 'grandfather', 'grandmother', 'other'];

    public const LINK_COLUMNS = ['relationship_type', 'is_primary_contact', 'is_emergency_contact', 'has_custody', 'can_pickup', 'is_active'];

    protected $table = 'public.guardians';

    public static function isValidIdentifier(mixed $id): bool
    {
        return is_string($id) && preg_match('/\A[1-9][0-9]{0,18}\z/', $id) === 1
            && (strlen($id) < 19 || strcmp($id, '9223372036854775807') <= 0);
    }

    public function routeNotificationForMail(): ?string
    {
        return $this->email;
    }

    public function routeNotificationForSms(): ?string
    {
        return $this->primary_phone;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'guardian_student', 'guardian_id', 'student_id')
            ->withPivot(self::LINK_COLUMNS)->withTimestamps();
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'user_id' => 'integer',
        ];
    }
}
