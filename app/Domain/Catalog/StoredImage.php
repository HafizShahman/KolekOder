<?php

namespace App\Domain\Catalog;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Images kept as files on the public disk, referenced by path, instead of
 * base64 blobs in the database: small to query and cacheable.
 */
abstract class StoredImage
{
    public const DISK = 'public';

    /** Folder on the disk, e.g. "shop-logos". */
    abstract protected function directory(): string;

    /** Store an upload under a new name for the owning record. */
    public function store(int $ownerId, UploadedFile $file): string
    {
        return $file->storeAs($this->directory(), $this->filename($ownerId, $file->extension() ?: 'png'), self::DISK);
    }

    /**
     * Write a "data:image/...;base64,..." image to the disk.
     *
     * @return string|null the stored path, or null when it is not a valid image data URI
     */
    public function storeDataUri(int $ownerId, string $dataUri): ?string
    {
        if (! preg_match('#^data:image/([a-z0-9.+-]+);base64,(.+)$#is', $dataUri, $m)) {
            return null;
        }

        $bytes = base64_decode($m[2], true);
        if ($bytes === false || $bytes === '') {
            return null;
        }

        $extension = match (strtolower($m[1])) {
            'jpeg', 'jpg', 'pjpeg' => 'jpg',
            'svg+xml' => 'svg',
            default => preg_replace('/[^a-z0-9]/', '', strtolower($m[1])) ?: 'png',
        };

        $path = $this->directory().'/'.$this->filename($ownerId, $extension);
        Storage::disk(self::DISK)->put($path, $bytes);

        return $path;
    }

    /** The file as a data URI again (for rolling a migration back), or null. */
    public function toDataUri(?string $path): ?string
    {
        $disk = Storage::disk(self::DISK);
        if (! $path || ! $disk->exists($path)) {
            return null;
        }

        return 'data:'.$disk->mimeType($path).';base64,'.base64_encode($disk->get($path));
    }

    /** Public URL of a stored image, or null. */
    public function url(?string $path): ?string
    {
        return $path ? Storage::disk(self::DISK)->url($path) : null;
    }

    public function delete(?string $path): void
    {
        if ($path) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    /** A new name per upload, so browsers and CDNs never show a stale image. */
    private function filename(int $ownerId, string $extension): string
    {
        return "{$ownerId}-".Str::lower(Str::random(12)).".{$extension}";
    }
}
