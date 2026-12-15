<?php

namespace App\Domain\Catalog;

use App\Models\Shop;
use Illuminate\Http\UploadedFile;

/** Shop logos as files on the public disk (shops.logo_path). */
class ShopLogo extends StoredImage
{
    public const DIRECTORY = 'shop-logos';

    protected function directory(): string
    {
        return self::DIRECTORY;
    }

    /** Store an uploaded logo, replacing (and deleting) the shop's old one. */
    public function replace(Shop $shop, UploadedFile $file): string
    {
        $path = $this->store($shop->id, $file);

        $this->delete($shop->logo_path);
        $shop->forceFill(['logo_path' => $path])->save();

        return $path;
    }
}
