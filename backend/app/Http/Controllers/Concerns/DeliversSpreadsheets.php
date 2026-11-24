<?php

namespace App\Http\Controllers\Concerns;

use App\Services\Audit\AuditLogger;
use App\Services\Reports\Spreadsheet;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Answers a report request with a CSV or XLSX download and records the export in the audit log.
 * The controller provides the $sheet and $audit services.
 */
trait DeliversSpreadsheets
{
    /**
     * @param  array<string, mixed>  $filters  The parsed query, including format
     * @param  list<string>  $headings
     * @param  iterable<array<int, scalar|null>>  $rows
     */
    private function deliver(string $name, array $filters, array $headings, iterable $rows): StreamedResponse
    {
        $format = $filters['format'] ?? 'csv';
        $applied = array_filter(array_diff_key($filters, ['format' => 0, 'after_id' => 0]), fn (mixed $value): bool => $value !== null);
        app(AuditLogger::class)->record('report.exported', 'report', $name, null, ['format' => $format, 'filters' => $applied]);

        return app(Spreadsheet::class)->download($name.'-'.CarbonImmutable::now()->toDateString(), $format, $headings, $rows);
    }
}
