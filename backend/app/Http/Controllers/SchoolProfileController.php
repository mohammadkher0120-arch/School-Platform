<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateSchoolProfileRequest;
use App\Models\SchoolProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SchoolProfileController extends Controller
{
    public function show(): JsonResponse
    {
        return $this->profileResponse(SchoolProfile::query()->find(SchoolProfile::SINGLETON_ID));
    }

    public function update(UpdateSchoolProfileRequest $request): JsonResponse
    {
        $attributes = $request->validated();

        [$profile, $status] = DB::transaction(function () use ($attributes): array {
            $profile = SchoolProfile::query()->lockForUpdate()->find(SchoolProfile::SINGLETON_ID);

            if ($profile === null) {
                if (! isset($attributes['name'])) {
                    throw ValidationException::withMessages(['name' => 'The name field is required to initialize the school profile.']);
                }

                $candidate = new SchoolProfile($attributes);
                $candidate->id = SchoolProfile::SINGLETON_ID;

                if ($candidate->saveOrIgnore(uniqueBy: 'id')) {
                    return [$candidate->refresh(), 201];
                }

                // A concurrent request inserted the singleton after the first read.
                $profile = SchoolProfile::query()->lockForUpdate()->find(SchoolProfile::SINGLETON_ID);
                abort_if($profile === null, 503, 'The school profile is temporarily unavailable.');
            }

            $profile->fill($attributes);

            if ($profile->isDirty() && ! $profile->save()) {
                abort(503, 'The school profile is temporarily unavailable.');
            }

            return [$profile, 200];
        });

        return $this->profileResponse($profile, $status);
    }

    private function profileResponse(?SchoolProfile $profile, int $status = 200): JsonResponse
    {
        return response()->json(
            ['data' => $profile === null ? null : [
                ...$profile->only($profile->getFillable()),
                'logo_url' => $profile->logo_path === null ? null : Storage::disk('public')->url($profile->logo_path),
            ]],
            $status,
            ['Cache-Control' => 'no-store, private'],
        );
    }
}
