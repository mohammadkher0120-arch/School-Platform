<?php

declare(strict_types=1);

namespace App\Services\Materials;

use App\Enums\MaterialType;
use App\Exceptions\ConflictException;
use App\Models\Group;
use App\Models\GroupMaterial;
use App\Models\User;
use App\Services\Files\PrivateFileStore;
use App\Services\Files\StoredFile;
use App\Services\Notifications\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class MaterialService
{
    public function __construct(
        private readonly PrivateFileStore $files,
        private readonly Notifier $notifier,
    ) {}

    /**
     * The group's materials in teaching order. Scheduled ones are listed only for the people who run the group.
     *
     * @return Collection<int, GroupMaterial>
     */
    public function list(Group $group, bool $includeScheduled): Collection
    {
        return $group->materials()
            ->when(! $includeScheduled, fn ($query) => $query->where('published_at', '<=', CarbonImmutable::now()))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array{type: string, title: string, description?: string|null, external_url?: string|null, sort_order?: int|null, published_at?: string|null}  $attributes
     */
    public function create(Group $group, User $uploader, array $attributes, ?UploadedFile $file): GroupMaterial
    {
        $type = MaterialType::from($attributes['type']);
        $stored = $type->isStoredFile() && $file !== null
            ? $this->files->store($file, config('institute.uploads.materials.directory').'/'.$group->id)
            : null;

        try {
            $material = DB::transaction(function () use ($group, $uploader, $attributes, $type, $stored): GroupMaterial {
                $material = new GroupMaterial([
                    'title' => $attributes['title'],
                    'description' => $attributes['description'] ?? null,
                    'sort_order' => $attributes['sort_order'] ?? 0,
                    'published_at' => $attributes['published_at'] ?? CarbonImmutable::now(),
                ]);
                $material->group_id = $group->id;
                $material->uploaded_by = $uploader->id;
                $material->type = $type;
                $this->attachSource($material, $type, $attributes['external_url'] ?? null, $stored);
                $material->save();

                return $material;
            });
        } catch (Throwable $exception) {
            $this->files->delete($stored?->path);

            throw $exception;
        }
        // Scheduled materials are not announced: students only learn about what they can already open.
        if ($material->isPublished()) {
            $this->notifier->materialPublished($material);
        }

        return $material;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(GroupMaterial $material, array $attributes): GroupMaterial
    {
        if (array_key_exists('external_url', $attributes) && $material->type !== MaterialType::Link) {
            throw new ConflictException('Only a link material has an external URL. Upload a new material to replace a file.', 'material_not_a_link', ['material_id' => $material->id]);
        }
        $material->fill($attributes)->save();

        return $material;
    }

    public function delete(GroupMaterial $material): void
    {
        $path = $material->file_path;
        DB::transaction(static fn () => GroupMaterial::query()->whereKey($material->id)->lockForUpdate()->firstOrFail()->delete());
        $this->files->delete($path);
    }

    public function download(GroupMaterial $material): StreamedResponse
    {
        if ($material->file_path === null) {
            throw new ConflictException('This material is a link and has no file to download.', 'material_not_a_file', ['material_id' => $material->id]);
        }

        return $this->files->download($material->file_path, $material->title);
    }

    private function attachSource(GroupMaterial $material, MaterialType $type, ?string $url, ?StoredFile $stored): void
    {
        if ($type === MaterialType::Link) {
            $material->external_url = $url;

            return;
        }
        $material->file_path = $stored?->path;
        $material->mime_type = $stored?->mimeType;
        $material->file_size = $stored?->size;
    }
}
