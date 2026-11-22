<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateSchoolSettingsRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class SchoolSettingsController extends Controller
{
    private const TABLE = 'public.school_settings';

    public function show(): JsonResponse
    {
        $definition = config('school_settings.terms_count');
        $key = $definition['key'];
        $setting = DB::table(self::TABLE)->where('key', $key)
            ->first(['value', ...array_keys($definition['metadata'])]);

        return $this->settingsResponse($key, $setting === null ? null : $this->storedValue($setting, $definition));
    }

    public function update(UpdateSchoolSettingsRequest $request): JsonResponse
    {
        $value = $request->validated()['terms_count'];
        $definition = config('school_settings.terms_count');
        $key = $definition['key'];

        DB::transaction(function () use ($definition, $key, $value): void {
            $metadata = $definition['metadata'];
            $encodedValue = json_encode($value, JSON_THROW_ON_ERROR);
            $query = DB::table(self::TABLE)->where('key', $key);
            $locked = (clone $query)->lockForUpdate();
            $columns = ['value', ...array_keys($metadata)];
            $setting = $locked->first($columns);

            if ($setting === null) {
                $created = DB::table(self::TABLE)->insertOrIgnoreReturning(
                    ['key' => $key, 'value' => $encodedValue, ...$metadata],
                    ['id'],
                    uniqueBy: 'key',
                );

                if ($created->isNotEmpty()) {
                    return;
                }

                $setting = $locked->first($columns);
                if ($setting === null) {
                    $this->unavailable();
                }
            }

            if ($this->storedValue($setting, $definition) !== $value) {
                $query->update(['value' => $encodedValue, 'updated_at' => now()]);
            }
        });

        return $this->settingsResponse($key, $value);
    }

    private function storedValue(object $setting, array $definition): ?int
    {
        foreach ($definition['metadata'] as $column => $expected) {
            if ($setting->{$column} !== $expected) {
                $this->unavailable();
            }
        }

        if ($setting->value === null || $setting->value === 'null') {
            return null;
        }

        $value = json_decode($setting->value);
        if (! is_int($value) || $value < $definition['min'] || $value > $definition['max']) {
            $this->unavailable();
        }

        return $value;
    }

    private function settingsResponse(string $key, ?int $value): JsonResponse
    {
        return response()->json(['data' => [$key => $value]], 200, ['Cache-Control' => 'no-store, private']);
    }

    private function unavailable(): never
    {
        abort(response()->json(['message' => 'The school settings are temporarily unavailable.'], 500));
    }
}
