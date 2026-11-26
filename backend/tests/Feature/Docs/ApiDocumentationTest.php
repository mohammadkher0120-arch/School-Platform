<?php

declare(strict_types=1);

namespace Tests\Feature\Docs;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * docs/api is the frontend's contract. Every route is documented exactly once under a "### `METHOD /path`" heading,
 * and the route index of the overview lists exactly the registered routes.
 */
final class ApiDocumentationTest extends TestCase
{
    /**
     * @return list<string>
     */
    private function registeredRoutes(): array
    {
        $routes = collect(Router::getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => str_starts_with($route->uri(), 'api/'))
            ->flatMap(fn (Route $route): array => array_map(
                fn (string $method): string => $method.' /'.$route->uri(),
                array_values(array_diff($route->methods(), ['HEAD'])),
            ))
            ->sort()->values()->all();

        return $routes;
    }

    public function test_every_route_is_documented_exactly_once(): void
    {
        $documented = [];
        foreach (glob(base_path('docs/api/0[1-9]_*.md')) ?: [] as $file) {
            preg_match_all('/^### `([A-Z]+) (\/api\/[^`]+)`$/m', (string) file_get_contents($file), $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $documented[] = $match[1].' '.$match[2];
            }
        }
        sort($documented);

        $this->assertSame($this->registeredRoutes(), $documented);
        $this->assertSame(array_unique($documented), $documented, 'A route is documented twice.');
    }

    public function test_the_overview_index_matches_the_router(): void
    {
        preg_match_all('/^\| (GET|POST|PUT|PATCH|DELETE) \| (\/api\/\S+) \|/m', (string) file_get_contents(base_path('docs/api/00_OVERVIEW_AND_CONVENTIONS.md')), $matches, PREG_SET_ORDER);
        $indexed = array_map(static fn (array $match): string => $match[1].' '.$match[2], $matches);
        sort($indexed);

        $this->assertSame($this->registeredRoutes(), $indexed);
        $this->assertStringContainsString('all **'.count($indexed).'** `/api` routes', (string) file_get_contents(base_path('docs/api/00_OVERVIEW_AND_CONVENTIONS.md')));
    }
}
