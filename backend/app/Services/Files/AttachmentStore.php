<?php

declare(strict_types=1);

namespace App\Services\Files;

use App\Models\Attachment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Several files per record (homework, submission, exam paper, exam attempt). Files are written before the database
 * transaction and removed again if it fails; rows removed inside a transaction have their files deleted after it.
 */
final class AttachmentStore
{
    public function __construct(private readonly PrivateFileStore $files) {}

    public static function maxFiles(): int
    {
        return (int) config('institute.uploads.max_files', 10);
    }

    /**
     * @param  list<UploadedFile>  $uploads
     * @return list<array{file: StoredFile, name: string}>
     */
    public function write(array $uploads, string $directory): array
    {
        $written = [];
        try {
            foreach ($uploads as $upload) {
                $written[] = ['file' => $this->files->store($upload, $directory), 'name' => $this->originalName($upload)];
            }
        } catch (Throwable $exception) {
            $this->discard($written);

            throw $exception;
        }

        return $written;
    }

    /**
     * Insert the rows for written files. Call inside the transaction that also writes the owner.
     *
     * @param  list<array{file: StoredFile, name: string}>  $written
     * @param  array<string, int>  $owner  one of assignment_id, submission_id, exam_id, attempt_id
     */
    public function attach(array $written, array $owner, ?int $uploaderId): void
    {
        foreach ($written as $item) {
            Attachment::query()->create($owner + [
                'path' => $item['file']->path,
                'original_name' => $item['name'],
                'mime_type' => mb_substr($item['file']->mimeType, 0, 150),
                'size_bytes' => $item['file']->size,
                'uploaded_by' => $uploaderId,
            ]);
        }
    }

    /**
     * Refuse more than the allowed number of files on one record (422 on `attachments`).
     */
    public function assertCapacity(int $existing, int $adding): void
    {
        if ($existing + $adding > self::maxFiles()) {
            throw ValidationException::withMessages(['attachments' => 'A record carries at most '.self::maxFiles().' files.']);
        }
    }

    /**
     * Delete the rows (inside the caller's transaction) and return their paths for removal after commit.
     *
     * @param  Collection<int, Attachment>  $attachments
     * @return list<string>
     */
    public function detach(Collection $attachments): array
    {
        $paths = $attachments->pluck('path')->map(static fn ($path): string => (string) $path)->values()->all();
        if ($attachments->isNotEmpty()) {
            Attachment::query()->whereKey($attachments->pluck('id')->all())->delete();
        }

        return $paths;
    }

    /**
     * @param  list<string>  $paths
     */
    public function removeFiles(array $paths): void
    {
        $this->files->delete(...$paths);
    }

    /**
     * @param  list<array{file: StoredFile, name: string}>  $written
     */
    public function discard(array $written): void
    {
        $this->files->delete(...array_map(static fn (array $item): string => $item['file']->path, $written));
    }

    public function download(Attachment $attachment): StreamedResponse
    {
        return $this->files->downloadAs($attachment->path, $attachment->original_name);
    }

    private function originalName(UploadedFile $upload): string
    {
        $name = trim(preg_replace('/[\x00-\x1F\x7F]+/u', '', $upload->getClientOriginalName()) ?? '');
        if ($name === '') {
            $name = 'file.'.($upload->getClientOriginalExtension() ?: 'bin');
        }

        return mb_substr($name, 0, 255);
    }
}
