<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Requests\UpdateSchoolLogoRequest;
use App\Models\SchoolProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class SchoolLogoController extends Controller
{
    use RespondsWithJson;

    private const DISK = 'public';

    public function update(UpdateSchoolLogoRequest $request): JsonResponse
    {
        $stored = Storage::disk(self::DISK)->putFile('school', $request->file('logo'));
        abort_if($stored === false, 503, 'The school logo is temporarily unavailable.');

        try {
            $previous = DB::transaction(function () use ($stored): ?string {
                $profile = $this->lockedProfile();
                $previous = $profile->logo_path;
                $profile->logo_path = $stored;
                $profile->save();

                return $previous;
            });
        } catch (\Throwable $exception) {
            Storage::disk(self::DISK)->delete($stored);

            throw $exception;
        }

        if ($previous !== null) {
            Storage::disk(self::DISK)->delete($previous);
        }

        return $this->respond(['logo_url' => Storage::disk(self::DISK)->url($stored)]);
    }

    public function destroy(): JsonResponse
    {
        $previous = DB::transaction(function (): ?string {
            $profile = $this->lockedProfile();
            $previous = $profile->logo_path;
            if ($previous !== null) {
                $profile->logo_path = null;
                $profile->save();
            }

            return $previous;
        });

        if ($previous !== null) {
            Storage::disk(self::DISK)->delete($previous);
        }

        return $this->respond(['logo_url' => null]);
    }

    private function lockedProfile(): SchoolProfile
    {
        $profile = SchoolProfile::query()->lockForUpdate()->find(SchoolProfile::SINGLETON_ID);
        if ($profile === null) {
            $this->conflict('Initialize the school profile before uploading a logo.');
        }

        return $profile;
    }
}
