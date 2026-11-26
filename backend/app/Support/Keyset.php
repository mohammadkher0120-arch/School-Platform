<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Keyset pagination for list endpoints: the query string parser, the cursor condition and the page envelope.
 * The cursor is the identifier of the last row of the previous page, whatever the natural sort order is.
 */
final class Keyset
{
    public const PAGE_SIZE = 50;

    /**
     * Parse the list query string: after_id plus the declared filters, each at most once.
     *
     * A filter is declared as a list of allowed values, 'text' (1-100 characters), 'id' or 'date'.
     * Anything else, including a repeated or unknown parameter, is rejected under after_id.
     *
     * @param  array<string, array<int, string>|string>  $filters
     * @return array<string, int|string|null>
     */
    public static function parse(Request $request, array $filters = []): array
    {
        $raw = (string) $request->server->get('QUERY_STRING', '');
        $result = ['after_id' => null] + array_fill_keys(array_keys($filters), null);
        if ($raw === '') {
            return $result;
        }
        $reject = static fn (string $field, string $message) => throw ValidationException::withMessages([$field => $message]);
        $seen = [];
        foreach (explode('&', $raw) as $pair) {
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $name = urldecode($name);
            $value = urldecode($value);
            if (($name !== 'after_id' && ! array_key_exists($name, $filters)) || isset($seen[$name])) {
                $reject('after_id', 'Supply only after_id and the documented filters, each once.');
            }
            $seen[$name] = true;
            if ($name === 'after_id') {
                $result['after_id'] = self::cursor($value);

                continue;
            }
            $rule = $filters[$name];
            $valid = match (true) {
                is_array($rule) => in_array($value, $rule, true),
                $rule === 'id' => preg_match('/\A[1-9][0-9]{0,18}\z/', $value) === 1 && (strlen($value) < 19 || strcmp($value, '9223372036854775807') <= 0),
                $rule === 'date' => preg_match('/\A(?!0000)[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $value) === 1 && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4)),
                default => trim($value) !== '' && mb_strlen($value) <= 100 && ! str_contains($value, "\0") && mb_check_encoding($value, 'UTF-8'),
            };
            if (! $valid) {
                $reject($name, 'Supply a valid value for this filter.');
            }
            $result[$name] = $rule === 'text' ? trim($value) : $value;
        }

        return $result;
    }

    /**
     * Validate one after_id value: a positive identifier within the bigint range. Leading zeros are ignored.
     */
    public static function cursor(string $value): int
    {
        $value = ltrim($value, '0');
        if (preg_match('/\A[1-9][0-9]{0,18}\z/', $value) !== 1 || (strlen($value) === 19 && strcmp($value, '9223372036854775807') > 0)) {
            throw ValidationException::withMessages(['after_id' => 'Supply one positive identifier within the bigint range.']);
        }

        return (int) $value;
    }

    /**
     * Order the query and keep only the rows after the cursor row in that order.
     *
     * The natural order is given as column => direction. All directions must match, and the table's id
     * is appended as the final tie-breaker, so the order is total. The cursor row is read from the same
     * table, which makes the cursor independent of which columns the order uses.
     *
     * @param  Builder|\Illuminate\Database\Query\Builder  $query
     * @param  array<string, 'asc'|'desc'>  $order
     */
    public static function apply($query, ?int $afterId, string $table, array $order): void
    {
        $direction = reset($order) ?: 'asc';
        $order += ['id' => $direction];
        $columns = implode(', ', array_map(static fn (string $column): string => '"'.$column.'"', array_keys($order)));
        if ($afterId !== null) {
            $operator = $direction === 'desc' ? '<' : '>';
            $query->whereRaw("($columns) $operator (select $columns from $table where id = ?)", [$afterId]);
        }
        foreach ($order as $column => $dir) {
            $query->orderBy($column, $dir);
        }
        $query->limit(self::PAGE_SIZE + 1);
    }

    /**
     * A case-insensitive LIKE pattern that matches the term literally anywhere in the value. Compare it with lower(column).
     */
    public static function contains(string $term): string
    {
        return '%'.addcslashes(mb_strtolower($term), '\\%_').'%';
    }

    /**
     * The response body for a PAGE_SIZE + 1 result set.
     *
     * @param  Collection<int, object>  $records
     * @return array{data: list<mixed>, meta: array{next_after_id: string|null}}
     */
    public static function page(Collection $records, callable $transform): array
    {
        $page = $records->take(self::PAGE_SIZE);

        return [
            'data' => $page->map($transform)->values()->all(),
            'meta' => ['next_after_id' => $records->count() > self::PAGE_SIZE ? (string) $page->last()->id : null],
        ];
    }
}
