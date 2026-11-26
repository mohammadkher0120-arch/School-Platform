<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Services\Groups\RosterEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A roster line: {"student": {...}, "<key>": {...}|null}.
 */
final class RosterResource
{
    /**
     * @param  list<RosterEntry>  $entries
     * @param  class-string<JsonResource>  $resource
     * @return list<array<string, mixed>>
     */
    public static function present(array $entries, string $key, string $resource, Request $request): array
    {
        return array_map(static fn (RosterEntry $entry): array => [
            'student' => StudentSummary::of($entry->student),
            $key => $entry->record === null ? null : (new $resource($entry->record))->resolve($request),
        ], $entries);
    }
}
