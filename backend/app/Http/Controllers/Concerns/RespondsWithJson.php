<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Support\Keyset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The shared response envelope for JSON controllers: {"data": ...} with an optional {"meta": ...}.
 */
trait RespondsWithJson
{
    /**
     * @param  array<string, mixed>  $meta
     */
    protected function respond(mixed $data, int $status = 200, array $meta = []): JsonResponse
    {
        if ($data instanceof JsonResource) {
            $data = $data->resolve(request());
        }
        $body = ['data' => $data] + ($meta === [] ? [] : ['meta' => $meta]);

        return response()->json($body, $status, ['Cache-Control' => 'no-store, private']);
    }

    /**
     * Respond with one keyset page of a PAGE_SIZE + 1 result set, each record shaped by the resource class.
     *
     * @param  Collection<int, object>  $records
     * @param  class-string<JsonResource>  $resource
     */
    protected function respondPage(Collection $records, string $resource): JsonResponse
    {
        $page = Keyset::page($records, static fn (object $record): array => (new $resource($record))->resolve(request()));

        return $this->respond($page['data'], 200, $page['meta']);
    }

    /**
     * @param  iterable<object>  $records
     * @param  class-string<JsonResource>  $resource
     */
    protected function respondCollection(iterable $records, string $resource): JsonResponse
    {
        return $this->respond($resource::collection($records)->resolve(request()));
    }
}
