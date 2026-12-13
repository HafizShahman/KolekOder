<?php

namespace App\Domain\Catalog;

use App\Models\Shop;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Shop logos live as files on the public disk (shops.logo_path) instead of
 * base64 blobs in the database, so they are small to query and cacheable.
 */
class ShopLogo
{
    public const DISK = 'public';

    public const DIRECTORY = 'shop-logos';

    /** Store an uploaded logo, replacing (and deleting) the shop's old one. */
    public function replace(Shop $shop, UploadedFile $file): string
    {
        $path = $file->storeAs(self::DIRECTORY, $this->filename($shop->id, $file->extension() ?: 'png'), self::DISK);

        $this->delete($shop->logo_path);
        $shop->forceFill(['logo_path' => $path])->save();

        return $path;
    }

    /**
     * Write a "data:image/...;base64,..." logo to the disk.
     *
     * @return string|null the stored path, or null when it is not a valid image data URI
     */
    public function storeDataUri(int $shopId, string $dataUri): ?string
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

        $path = self::DIRECTORY.'/'.$this->filename($shopId, $extension);
        Storage::disk(self::DISK)->put($path, $bytes);

        return $path;
    }

    /** Public URL of a stored logo, or null. */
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

    /** A new name per upload, so browsers and CDNs never show a stale logo. */
    private function filename(int $shopId, string $extension): string
    {
        return "{$shopId}-".Str::lower(Str::random(12)).".{$extension}";
    }
}
