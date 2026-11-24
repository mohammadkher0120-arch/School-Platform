<?php

namespace App\Services\Reports;

use Generator;
use Illuminate\Database\Query\Builder;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams tabular data as a CSV or XLSX download.
 *
 * Money and decimals arrive as strings and stay strings, so the file holds exactly what the database holds. A text
 * cell that a spreadsheet could read as a formula is prefixed with an apostrophe, so a student name such as
 * "=HYPERLINK(...)" cannot run when the file is opened.
 */
class Spreadsheet
{
    public const FORMATS = ['csv', 'xlsx'];

    private const TYPES = [
        'csv' => 'text/csv; charset=UTF-8',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    /**
     * @param  list<string>  $headings
     * @param  iterable<array<int, scalar|null>>  $rows
     */
    public function download(string $name, string $format, array $headings, iterable $rows): StreamedResponse
    {
        $writer = $format === 'xlsx' ? new XlsxWriter : new CsvWriter;

        return response()->streamDownload(function () use ($writer, $headings, $rows): void {
            $writer->openToFile('php://output');
            $writer->addRow(Row::fromValues($this->safe($headings)));
            foreach ($rows as $row) {
                $writer->addRow(Row::fromValues($this->safe($row)));
            }
            $writer->close();
        }, "{$name}.{$format}", [
            'Content-Type' => self::TYPES[$format], 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @param  array<int, scalar|null>  $cells
     * @return list<scalar|null>
     */
    private function safe(array $cells): array
    {
        return array_map(fn (mixed $cell): mixed => is_string($cell) && ! is_numeric($cell) && preg_match('/\A[=+\-@\t\r]/', $cell) === 1 ? "'".$cell : $cell, array_values($cells));
    }

    /**
     * Map the records of a query to rows one at a time, without holding them all in memory.
     *
     * @return Generator<int, array<int, scalar|null>>
     */
    public static function rowsOf(Builder $query, callable $map): Generator
    {
        foreach ($query->cursor() as $record) {
            yield $map($record);
        }
    }
}
