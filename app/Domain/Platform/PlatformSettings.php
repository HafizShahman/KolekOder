<?php

namespace App\Domain\Platform;

use Illuminate\Support\Facades\DB;

/**
 * Platform-wide settings kept in the database (Admin › Settings). Anything not
 * saved yet falls back to DEFAULTS, so a fresh install works untouched.
 */
class PlatformSettings
{
    public const DEFAULTS = [
        'support_email' => null,          // shown in emails as the reply-to address
        'welcome_email' => true,          // send a welcome when a shop signs up
        'reminders' => true,              // let the daily cron send reminders
        'setup_after_days' => 2,          // remind owners who have not finished setup
        'trial_ending_days' => 3,         // remind owners this many days before the trial ends
        'quiet_after_days' => 14,         // nudge shops that took no orders for this long
    ];

    public function all(): array
    {
        $saved = DB::table('platform_settings')->pluck('value', 'key')
            ->map(fn ($v) => json_decode($v, true))->all();

        return array_merge(self::DEFAULTS, array_intersect_key($saved, self::DEFAULTS));
    }

    public function get(string $key): mixed
    {
        return $this->all()[$key] ?? null;
    }

    public function update(array $values): array
    {
        foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
            DB::table('platform_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => json_encode($value), 'updated_at' => now(), 'created_at' => now()],
            );
        }

        return $this->all();
    }
}
