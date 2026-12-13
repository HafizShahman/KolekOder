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
            'shop_name', 'initial', 'shop_address', 'phone', 'business_type', 'day_start_time', 'redemption_threshold', 'redemption_reward',
        ]));

        if (array_key_exists('closures', $data)) {
            $attributes['closures'] = $this->closures($data['closures']);
        }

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

    /**
     * Closures & holidays, sorted by date, past ones dropped: each is a date,
     * a note and optional special hours (no hours = closed all day).
     */
    private function closures(mixed $value): array
    {
        $list = is_string($value) ? json_decode($value, true) : $value;
        $time = '/^([01]\d|2[0-3]):[0-5]\d$/';
        $out = [];
        foreach (is_array($list) ? $list : [] as $c) {
            $date = $c['date'] ?? null;
            if (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < today()->toDateString()) {
                continue;
            }
            $start = $c['start_time'] ?? null;
            $end = $c['end_time'] ?? null;
            $special = is_string($start) && is_string($end) && preg_match($time, $start) && preg_match($time, $end);
            $out[$date] = array_filter([
                'date' => $date,
                'note' => mb_substr(strip_tags((string) ($c['note'] ?? '')), 0, 60) ?: null,
                'start_time' => $special ? $start : null,
                'end_time' => $special ? $end : null,
            ], fn ($v) => $v !== null);
        }
        ksort($out);

        return array_values(array_slice($out, 0, 60));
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
