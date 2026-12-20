<?php

namespace App\Domain\Catalog;

use App\Models\Shop;
use Illuminate\Http\UploadedFile;

/** The shop's own DuitNow QR image, shown at the counter when a customer pays by QR (shops.duitnow_qr_path). */
class ShopDuitnowQr extends StoredImage
{
    public const DIRECTORY = 'duitnow-qr';

    protected function directory(): string
    {
        return self::DIRECTORY;
    }

    public function replace(Shop $shop, UploadedFile $file): string
    {
        $path = $this->store($shop->id, $file);

        $this->delete($shop->duitnow_qr_path);
        $shop->forceFill(['duitnow_qr_path' => $path])->save();

        return $path;
    }

    public function remove(Shop $shop): void
    {
        $this->delete($shop->duitnow_qr_path);
        $shop->forceFill(['duitnow_qr_path' => null, 'counter_qr' => false])->save();
    }
}
