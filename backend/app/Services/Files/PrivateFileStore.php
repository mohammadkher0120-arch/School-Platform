<?php

declare(strict_types=1);

namespace App\Services\Files;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Uploaded files live on a disk that is never served directly. They are written under a random name and only leave
 * through download(), which the authorized endpoints call.
 */
final class PrivateFileStore
{
    public function store(UploadedFile $file, string $directory): StoredFile
    {
        $path = $this->disk()->putFile($directory, $file);
        if ($path === false) {
            throw new RuntimeException('The uploaded file could not be written to private storage.');
        }

        return new StoredFile($path, (string) ($file->getMimeType() ?? 'application/octet-stream'), (int) $file->getSize());
    }

    /**
     * Remove files that are no longer referenced. Missing files are ignored.
     */
    public function delete(?string ...$paths): void
    {
        $paths = array_values(array_filter($paths, static fn (?string $path): bool => $path !== null));
        if ($paths !== []) {
            $this->disk()->delete($paths);
        }
    }

    /**
     * Stream the file as an attachment named after the record it belongs to.
     */
    public function download(string $path, string $title): StreamedResponse
    {
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $name = trim(preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', ' ', $title) ?? '') ?: 'download';

        return $this->disk()->download($path, Str::limit($name, 120, '').($extension === '' ? '' : '.'.$extension));
    }

    /**
     * Stream the file under the name it was uploaded with.
     */
    public function downloadAs(string $path, string $filename): StreamedResponse
    {
        $name = trim(preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', ' ', $filename) ?? '') ?: 'download';

        return $this->disk()->download($path, Str::limit($name, 150, ''));
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('institute.uploads.disk'));
    }
}
