<?php

declare(strict_types=1);

namespace App\Services\Settings;

use App\Models\InstituteProfile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class InstituteProfileService
{
    /**
     * The stored profile, or an unsaved one named after the application until the administrator fills it in.
     */
    public function current(): InstituteProfile
    {
        return InstituteProfile::query()->find(InstituteProfile::SINGLETON_ID)
            ?? new InstituteProfile(['name' => (string) config('app.name')]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(array $attributes): InstituteProfile
    {
        return DB::transaction(function () use ($attributes): InstituteProfile {
            $profile = $this->locked() ?? new InstituteProfile;
            $profile->id = InstituteProfile::SINGLETON_ID;
            $profile->fill($attributes)->save();

            return $profile;
        });
    }

    /**
     * Store the new logo, point the profile at it and delete the previous file once the change is committed.
     */
    public function replaceLogo(UploadedFile $file): InstituteProfile
    {
        $disk = Storage::disk((string) config('institute.uploads.public_disk'));
        $stored = $disk->putFile((string) config('institute.uploads.logo.directory'), $file);
        if ($stored === false) {
            throw new RuntimeException('The logo could not be written to storage.');
        }

        try {
            [$profile, $previous] = DB::transaction(function () use ($stored): array {
                $profile = $this->locked() ?? new InstituteProfile(['name' => (string) config('app.name')]);
                $profile->id = InstituteProfile::SINGLETON_ID;
                $previous = $profile->logo_path;
                $profile->logo_path = $stored;
                $profile->save();

                return [$profile, $previous];
            });
        } catch (Throwable $exception) {
            $disk->delete($stored);

            throw $exception;
        }

        if ($previous !== null) {
            $disk->delete($previous);
        }

        return $profile;
    }

    public function logoUrl(InstituteProfile $profile): ?string
    {
        if ($profile->logo_path === null) {
            return null;
        }
        $name = (string) config('institute.uploads.public_disk');

        // A local public disk is served by the web server from /storage. Any other disk (an object-storage bucket kept
        // private) is read through the application, so the bucket never needs to be public.
        return config("filesystems.disks.{$name}.driver") === 'local'
            ? Storage::disk($name)->url($profile->logo_path)
            : url('/api/settings/profile/logo').'?v='.substr(hash('sha256', $profile->logo_path), 0, 12);
    }

    /** Streams the current logo, or null when there is none (or the file is missing). */
    public function logoResponse(InstituteProfile $profile): ?StreamedResponse
    {
        if ($profile->logo_path === null) {
            return null;
        }
        $disk = Storage::disk((string) config('institute.uploads.public_disk'));
        if (! $disk->exists($profile->logo_path)) {
            return null;
        }

        return $disk->response($profile->logo_path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    private function locked(): ?InstituteProfile
    {
        return InstituteProfile::query()->lockForUpdate()->find(InstituteProfile::SINGLETON_ID);
    }
}
