<?php

namespace App\Domain\Catalog;

use App\Models\Shop;
use Illuminate\Http\UploadedFile;

/**
 * A shop's own details, opening hours and brand colours.
 */
class ShopSettingsService
{
    public function __construct(private ShopLogo $logos) {}

    /**
     * @param  array{shop_name: string, initial?: string|null, shop_address?: string|null, day_start_time?: string|null,
     *               redemption_threshold?: int|null, redemption_reward?: string|null, operation_hours?: string|array|null}  $data
     */
    public function updateDetails(Shop $shop, array $data, ?UploadedFile $logo = null, ?UploadedFile $sound = null): Shop
    {
        $attributes = array_intersect_key($data, array_flip([
            'shop_name', 'initial', 'shop_address', 'day_start_time', 'redemption_threshold', 'redemption_reward',
        ]));

        if (array_key_exists('operation_hours', $data)) {
            $hours = $data['operation_hours'];
            // The form posts the weekly schedule as a JSON string (multipart upload).
            $attributes['operation_hours'] = is_string($hours) ? json_decode($hours, true) : $hours;
        }

        if ($sound) {
            $attributes['notification_sound'] = $this->toDataUri($sound);
        }

        $shop->update($attributes);

        if ($logo) {
            $this->logos->replace($shop, $logo);
        }

        return $shop;
    }

    public function updateColors(Shop $shop, string $primary, ?string $secondary, ?string $theme): Shop
    {
        $shop->update([
            'color_setting' => [
                'primary' => $primary,
                'secondary' => $secondary,
                'theme' => $theme ?? 'light',
            ],
        ]);

        return $shop;
    }

    private function toDataUri(UploadedFile $file): string
    {
        return 'data:'.$file->getMimeType().';base64,'.base64_encode(file_get_contents($file->getRealPath()));
    }
}
