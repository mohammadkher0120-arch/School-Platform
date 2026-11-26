<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Written only by database triggers.
 *
 * @property int $id
 * @property int $student_id
 * @property string $entry_type
 * @property string $direction
 * @property string $amount
 * @property string $description
 * @property string|null $running_balance selected by StudentAccountService::statement()
 */
class LedgerEntry extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'running_balance' => 'decimal:2'];
    }
}
