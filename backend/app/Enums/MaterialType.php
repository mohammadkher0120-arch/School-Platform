<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * A lecture material is either a stored file (a PDF, a video or any other allowed file) or an external link.
 */
enum MaterialType: string
{
    case Pdf = 'pdf';
    case Video = 'video';
    case File = 'file';
    case Link = 'link';

    public function isStoredFile(): bool
    {
        return $this !== self::Link;
    }

    /**
     * The file extensions this type accepts, or null when any configured material extension is accepted.
     *
     * @return list<string>|null
     */
    public function requiredExtensions(): ?array
    {
        return match ($this) {
            self::Pdf => ['pdf'],
            self::Video => ['mp4', 'webm'],
            default => null,
        };
    }
}
