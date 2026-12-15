<?php

namespace App\Domain\Catalog;

/** Product photos as files on the public disk (products.image_path). */
class ProductImage extends StoredImage
{
    public const DIRECTORY = 'product-images';

    protected function directory(): string
    {
        return self::DIRECTORY;
    }
}
