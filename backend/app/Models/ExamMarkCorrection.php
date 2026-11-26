<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An append-only entry: the database rejects any change or removal.
 *
 * @property int $id
 * @property int $exam_mark_id
 * @property string|null $old_score
 * @property string|null $new_score
 * @property string $reason
 * @property int $corrected_by
 */
class ExamMarkCorrection extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['exam_mark_id', 'old_score', 'new_score', 'reason', 'corrected_by'];

    protected function casts(): array
    {
        return [
            'old_score' => 'decimal:2',
            'new_score' => 'decimal:2',
        ];
    }

    public function corrector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }
}
