<?php

namespace App\Domain\Ordering;

use App\Domain\Orders\OrderStatus;
use App\Models\Order;
use App\Models\Shop;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Pickup time slots: every `pickup_slot_minutes` inside the day's opening
 * hours, no earlier than now + `pickup_lead_minutes`, with at most
 * `pickup_slot_capacity` orders each (null = no limit).
 */
class PickupSlots
{
    /** How many days ahead customers can pre-order. */
    public const DAYS_AHEAD = 2;

    /**
     * @return Collection<int, array{time: string, label: string, available: bool, remaining: int|null}>
     */
    public function forDate(Shop $shop, CarbonInterface $date, ?CarbonInterface $now = null): Collection
    {
        $now = Carbon::instance($now ?? now());
        [$open, $close] = $this->openingFor($shop, $date) ?? [null, null];

        if (! $open) {
            return collect();
        }

        $step = max(5, (int) $shop->pickup_slot_minutes);
        $earliest = $now->copy()->addMinutes((int) $shop->pickup_lead_minutes);

        $taken = Order::where('shop_id', $shop->id)
            ->whereBetween('pickup_at', [$open, $close])
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->selectRaw('pickup_at, count(*) as n')
            ->groupBy('pickup_at')
            ->pluck('n', 'pickup_at')
            ->mapWithKeys(fn ($n, $at) => [Carbon::parse($at)->format('Y-m-d H:i') => (int) $n]);

        $slots = collect();
        for ($t = $open->copy(); $t->lt($close); $t->addMinutes($step)) {
            if ($t->lt($earliest)) {
                continue;
            }
            $used = $taken[$t->format('Y-m-d H:i')] ?? 0;
            $remaining = $shop->pickup_slot_capacity ? max(0, $shop->pickup_slot_capacity - $used) : null;
            $slots->push([
                'time' => $t->toIso8601String(),
                'label' => $t->format('g:ia'),
                'available' => $remaining === null || $remaining > 0,
                'remaining' => $remaining,
            ]);
        }

        return $slots;
    }

    /** Today and the next days that have any slots left. */
    public function dates(Shop $shop, ?CarbonInterface $now = null): Collection
    {
        $now = Carbon::instance($now ?? now());

        return collect(range(0, self::DAYS_AHEAD))
            ->map(fn ($i) => $now->copy()->startOfDay()->addDays($i))
            ->filter(fn (Carbon $d) => $this->forDate($shop, $d, $now)->contains('available', true))
            ->map(fn (Carbon $d) => $d->toDateString())
            ->values();
    }

    /**
     * The pickup time as a slot start, or an exception saying why not.
     *
     * @throws OrderingException
     */
    public function assertBookable(Shop $shop, CarbonInterface $pickupAt, ?CarbonInterface $now = null): Carbon
    {
        if (! $shop->pickup_scheduling_enabled) {
            throw new OrderingException('This shop does not take orders for a later time.');
        }

        $pickupAt = Carbon::instance($pickupAt)->setTimezone(config('app.timezone'))->seconds(0);
        $now = Carbon::instance($now ?? now());

        if ($pickupAt->gt($now->copy()->addDays(self::DAYS_AHEAD + 1)->startOfDay())) {
            throw new OrderingException('Pick a time within the next '.(self::DAYS_AHEAD + 1).' days.');
        }

        $slot = $this->forDate($shop, $pickupAt->copy()->startOfDay(), $now)
            ->firstWhere('time', $pickupAt->toIso8601String());

        if (! $slot) {
            throw new OrderingException('That pickup time is not available. Please choose another.');
        }
        if (! $slot['available']) {
            throw new OrderingException('That pickup time is full. Please choose another.');
        }

        return $pickupAt;
    }

    /**
     * Opening and closing time for the shift that starts on $date, or null
     * when closed. Shops without hours are open all day.
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    private function openingFor(Shop $shop, CarbonInterface $date): ?array
    {
        $day = Carbon::instance($date)->startOfDay();

        if (empty($shop->operation_hours) && ! $shop->closureOn($day)) {
            return [$day->copy(), $day->copy()->endOfDay()];
        }

        $conf = $shop->hoursForDate($day);
        if (! $conf || ($conf['is_closed'] ?? false) || empty($conf['start_time'])) {
            return null;
        }

        $open = Carbon::parse($day->toDateString().' '.$conf['start_time']);
        $close = Carbon::parse($day->toDateString().' '.($conf['end_time'] ?? '23:59'));
        if ($close->lte($open)) {
            $close->addDay();
        }

        return [$open, $close];
    }
}
