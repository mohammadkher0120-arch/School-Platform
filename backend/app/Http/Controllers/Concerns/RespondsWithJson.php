<?php

namespace App\Http\Controllers\Concerns;

use App\Exceptions\DomainConflict;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The shared response envelope, keyset pagination and ID handling for JSON controllers.
 */
trait RespondsWithJson
{
    private const PAGE_SIZE = 50;

    protected function respond(mixed $data, int $status = 200, array $meta = []): JsonResponse
    {
        $body = ['data' => $data] + ($meta === [] ? [] : ['meta' => $meta]);

        return response()->json($body, $status, ['Cache-Control' => 'no-store, private']);
    }

    protected function message(string $message, int $status): JsonResponse
    {
        return response()->json(['message' => $message], $status, ['Cache-Control' => 'no-store, private']);
    }

    protected function conflict(string $message): never
    {
        throw new DomainConflict($message);
    }

    /**
     * Whether lock and serialization failures answer with a generic 409. Controllers that map them to
     * their own messages return false.
     */
    public function handlesContentionGenerically(): bool
    {
        return true;
    }

    /**
     * Parse the list query string: after_id plus the declared filters, each at most once.
     *
     * A filter is declared as a list of allowed values, 'text' (1-100 characters), 'id' or 'date'.
     * Anything else, including a repeated or unknown parameter, is rejected under after_id.
     *
     * @param  array<string, array<int, string>|string>  $filters
     * @return array<string, int|string|null>
     */
    protected function listQuery(Request $request, array $filters = []): array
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
                $value = ltrim($value, '0');
                if (preg_match('/\A[1-9][0-9]{0,18}\z/', $value) !== 1 || (strlen($value) === 19 && strcmp($value, '9223372036854775807') > 0)) {
                    $reject('after_id', 'Supply one positive identifier within the bigint range.');
                }
                $result['after_id'] = (int) $value;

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
     * Escape LIKE wildcards so a search term matches literally.
     */
    protected function likePattern(string $term): string
    {
        return '%'.addcslashes($term, '\%_').'%';
    }

    /**
     * Resolve a positive bigint path ID or end the request with 404.
     */
    protected function identifier(string $id): int
    {
        abort_unless(preg_match('/\A[1-9][0-9]{0,18}\z/', $id) === 1
            && (strlen($id) < 19 || strcmp($id, '9223372036854775807') <= 0), 404);

        return (int) $id;
    }

    /**
     * The single accepted after_id query parameter, or null when no query string is present.
     */
    protected function afterId(Request $request): ?int
    {
        $query = $request->query->all();
        $raw = (string) $request->server->get('QUERY_STRING', '');
        if ($query === [] && $raw === '') {
            return null;
        }

        [$key, $value] = array_pad(explode('=', $raw, 2), 2, '');
        $value = ltrim(urldecode($value), '0');
        if (array_keys($query) !== ['after_id'] || urldecode($key) !== 'after_id' || str_contains($raw, '&')
            || preg_match('/\A[1-9][0-9]{0,18}\z/', $value) !== 1
            || (strlen($value) === 19 && strcmp($value, '9223372036854775807') > 0)) {
            throw ValidationException::withMessages(['after_id' => 'Supply one positive identifier within the bigint range.']);
        }

        return (int) $value;
    }

    /**
     * Respond with one page of a PAGE_SIZE + 1 keyset query ordered by id.
     *
     * @param  Collection<int, object>  $records
     */
    protected function page(Collection $records, callable $transform): JsonResponse
    {
        $page = $records->take(self::PAGE_SIZE);
        $next = $records->count() > self::PAGE_SIZE ? (string) $page->last()->id : null;

        return $this->respond($page->map($transform)->values()->all(), 200, ['next_after_id' => $next]);
    }
}
