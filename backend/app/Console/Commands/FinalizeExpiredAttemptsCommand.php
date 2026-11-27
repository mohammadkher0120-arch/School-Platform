<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Exams\AttemptFinalizer;
use Illuminate\Console\Command;

/**
 * Hands in every online exam attempt whose time ran out, so the teacher is notified and choice questions are scored
 * even when the student closed the page. Scheduled every minute; reading attempts also closes expired ones.
 */
final class FinalizeExpiredAttemptsCommand extends Command
{
    protected $signature = 'exams:finalize-expired';

    protected $description = 'Hand in online exam attempts whose time ran out';

    public function handle(AttemptFinalizer $finalizer): int
    {
        $count = $finalizer->finalizeExpired();
        $this->components->info("Closed {$count} expired attempt(s).");

        return self::SUCCESS;
    }
}
