<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Shared behaviour of the small coded catalogs (rooms, departments, staff positions):
 * a keyset list with search, a detail, creation with an immutable code and partial updates.
 */
abstract class CatalogController extends Controller
{
    use RespondsWithJson;

    /** @return class-string<Model> */
    abstract protected function modelClass(): string;

    abstract protected function present(Model $record): array;

    /** @return list<string> */
    protected function searchColumns(): array
    {
        return ['code', 'name_ar', 'name_en'];
    }

    /** Extra filters as name => allowed values, 'text' or 'id'. */
    protected function extraFilters(): array
    {
        return [];
    }

    protected function applyFilter(Builder $query, string $name, string $value): void
    {
        $query->where($name, $value);
    }

    /** Raise a conflict when the change is not allowed for the current record. */
    protected function guardUpdate(Model $record, array $attributes): void {}

    protected function indexResponse(Request $request): JsonResponse
    {
        $filters = $this->listQuery($request, ['q' => 'text', 'is_active' => ['true', 'false'], ...$this->extraFilters()]);
        $query = $this->modelClass()::query()->orderBy('id')->limit(self::PAGE_SIZE + 1);
        if ($filters['after_id'] !== null) {
            $query->where('id', '>', $filters['after_id']);
        }
        if ($filters['is_active'] !== null) {
            $query->where('is_active', $filters['is_active'] === 'true');
        }
        if ($filters['q'] !== null) {
            $pattern = $this->likePattern($filters['q']);
            $query->where(function (Builder $match) use ($pattern): void {
                foreach ($this->searchColumns() as $column) {
                    $match->orWhere($column, 'ilike', $pattern);
                }
            });
        }
        foreach (array_keys($this->extraFilters()) as $name) {
            if ($filters[$name] !== null) {
                $this->applyFilter($query, $name, $filters[$name]);
            }
        }

        return $this->page($query->get(), $this->present(...));
    }

    protected function showResponse(string $id): JsonResponse
    {
        return $this->respond($this->present($this->find($id)));
    }

    protected function storeResponse(array $attributes): JsonResponse
    {
        $record = DB::transaction(function () use ($attributes): Model {
            $record = new ($this->modelClass());
            $record->forceFill($attributes)->save();

            return $record->refresh();
        });

        return $this->respond($this->present($record), 201);
    }

    protected function updateResponse(string $id, array $attributes): JsonResponse
    {
        $record = DB::transaction(function () use ($id, $attributes): Model {
            $record = $this->find($id, lock: true);
            $record->fill($attributes);
            if ($record->isDirty()) {
                $this->guardUpdate($record, $attributes);
                $record->save();
            }

            return $record;
        });

        return $this->respond($this->present($record));
    }

    protected function find(string $id, bool $lock = false): Model
    {
        $this->identifier($id);
        $query = $this->modelClass()::query();
        if ($lock) {
            $query->lockForUpdate();
        }
        $record = $query->find($id);
        abort_if($record === null, 404);

        return $record;
    }
}
