<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An append-only entry: the database rejects any change or removal.
 *
 * @property int $id
 * @property int $attendance_record_id
 * @property string $old_status
 * @property string $new_status
 * @property string $reason
 * @property int $corrected_by
 */
class AttendanceCorrection extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['attendance_record_id', 'old_status', 'new_status', 'reason', 'corrected_by'];

    public function corrector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }
}
