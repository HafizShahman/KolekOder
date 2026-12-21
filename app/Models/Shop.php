<?php

namespace App\Models;

use App\Domain\Catalog\ShopDuitnowQr;
use App\Domain\Catalog\ShopLogo;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shop extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'shop_name', 'initial', 'notification_sound', 'shop_address', 'color_setting', 'day_start_time', 'is_active', 'redemption_threshold', 'redemption_reward', 'operation_hours', 'tables_enabled', 'pickup_scheduling_enabled', 'pickup_slot_minutes', 'pickup_lead_minutes', 'pickup_slot_capacity', 'skip_preparing', 'pay_at_counter', 'counter_card', 'counter_qr', 'duitnow_qr_path', 'plan_id', 'trial_ends_at', 'closures', 'phone', 'business_type', 'grace_extended_until', 'onboarded_at'];

    public const BUSINESS_TYPES = ['food_beverage', 'bakery_cafe', 'retail', 'services', 'other'];

    /**
     * The API has always sent the logo as "shop_logo"; it is now the public
     * URL of the file at logo_path instead of a base64 data URI.
     */
    protected $appends = ['shop_logo', 'duitnow_qr'];

    protected $hidden = ['logo_path', 'duitnow_qr_path'];

    protected $casts = [
        'color_setting' => 'array',
        'is_active' => 'boolean',
        'redemption_threshold' => 'integer',
        'operation_hours' => 'array',
        'tables_enabled' => 'boolean',
        'pickup_scheduling_enabled' => 'boolean',
        'pay_at_counter' => 'boolean',
        'skip_preparing' => 'boolean',
        'counter_card' => 'boolean',
        'counter_qr' => 'boolean',
        'trial_ends_at' => 'date',
        'grace_extended_until' => 'date',
        'onboarded_at' => 'datetime',
        'closures' => 'array',
        'pickup_slot_minutes' => 'integer',
        'pickup_lead_minutes' => 'integer',
        'pickup_slot_capacity' => 'integer',
    ];

    /** The owner always has an owner membership, so staff and owners resolve their shop the same way. */
    protected static function booted(): void
    {
        static::created(function (Shop $shop) {
            if ($shop->user_id) {
                ShopStaff::firstOrCreate(
                    ['user_id' => $shop->user_id],
                    ['shop_id' => $shop->id, 'role' => 'owner', 'status' => ShopStaff::ACTIVE, 'joined_at' => now()]
                );
            }
        });
    }

    public function tables(): HasMany
    {
        return $this->hasMany(ShopTable::class)->orderBy('sort_order')->orderBy('id');
    }

    public function staff(): HasMany
    {
        return $this->hasMany(ShopStaff::class);
    }

    protected function duitnowQr(): Attribute
    {
        return Attribute::get(fn () => app(ShopDuitnowQr::class)->url($this->duitnow_qr_path));
    }

    protected function shopLogo(): Attribute
    {
        return Attribute::get(fn () => app(ShopLogo::class)->url($this->logo_path));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function promos(): HasMany
    {
        return $this->hasMany(Promo::class);
    }

    public function loyaltyTiers(): HasMany
    {
        return $this->hasMany(LoyaltyTier::class)->orderBy('min_stamps');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(ShopSubscription::class);
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(Redemption::class);
    }

    /**
     * Get operation hours for a specific day of the week.
     */
    public function getOperationHoursForDay(int $dayOfWeek): ?array
    {
        $hours = $this->operation_hours;
        if (! is_array($hours)) {
            return null;
        }

        foreach ($hours as $key => $val) {
            if (is_array($val) && isset($val['day']) && (int) $val['day'] === $dayOfWeek) {
                return $val;
            }
            if ((int) $key === $dayOfWeek && is_array($val)) {
                return $val;
            }
        }

        return null;
    }

    /** A closure or special hours set for that date, if any. */
    public function closureOn(CarbonInterface $date): ?array
    {
        $day = $date->toDateString();
        foreach ($this->closures ?? [] as $c) {
            if (($c['date'] ?? null) === $day) {
                return $c;
            }
        }

        return null;
    }

    /**
     * Hours for a calendar date: a closure (closed, or its special hours)
     * wins over the weekly hours. Shops without weekly hours are open all day.
     */
    public function hoursForDate(CarbonInterface $date): ?array
    {
        if ($closure = $this->closureOn($date)) {
            return empty($closure['start_time'])
                ? ['is_closed' => true]
                : ['is_closed' => false, 'start_time' => $closure['start_time'], 'end_time' => $closure['end_time'] ?? '23:59'];
        }
        if (empty($this->operation_hours)) {
            return ['is_closed' => false, 'start_time' => '00:00', 'end_time' => '23:59'];
        }

        return $this->getOperationHoursForDay($date->dayOfWeek);
    }

    /**
     * Check if the shop is closed at the given datetime (defaults to now).
     */
    public function isClosed(?Carbon $date = null): bool
    {
        $now = $date ?: now();

        if (empty($this->operation_hours) && empty($this->closures)) {
            return false;
        }

        // Shop is open if $now falls within yesterday's or today's active shift
        // Yesterday's shift check
        $yesterday = $now->copy()->subDay();
        $yesterdayConf = $this->hoursForDate($yesterday);
        if ($yesterdayConf && ! ($yesterdayConf['is_closed'] ?? false)) {
            $yStart = Carbon::parse($yesterday->toDateString().' '.($yesterdayConf['start_time'] ?? '00:00'));
            $yEnd = Carbon::parse($yesterday->toDateString().' '.($yesterdayConf['end_time'] ?? '23:59'));
            if ($yEnd->lte($yStart)) {
                $yEnd->addDay();
            }
            if ($now->gte($yStart) && $now->lt($yEnd)) {
                return false;
            }
        }

        // Today's shift check
        $todayConf = $this->hoursForDate($now);
        if ($todayConf && ! ($todayConf['is_closed'] ?? false)) {
            $tStart = Carbon::parse($now->toDateString().' '.($todayConf['start_time'] ?? '00:00'));
            $tEnd = Carbon::parse($now->toDateString().' '.($todayConf['end_time'] ?? '23:59'));
            if ($tEnd->lte($tStart)) {
                $tEnd->addDay();
            }
            if ($now->gte($tStart) && $now->lt($tEnd)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get the business date range for a given date (defaults to now).
     */
    public function getBusinessDateRange(?Carbon $date = null): array
    {
        $now = $date ?: now();
        $hours = $this->operation_hours;

        if (empty($hours)) {
            $dayStartTime = $this->day_start_time ?: '00:00';
            $currentDate = $now->copy()->startOfDay();
            $startOfShiftToday = Carbon::parse($currentDate->toDateString().' '.$dayStartTime);

            if ($now->lt($startOfShiftToday)) {
                $start = $startOfShiftToday->copy()->subDay();
                $end = $startOfShiftToday->copy();
            } else {
                $start = $startOfShiftToday->copy();
                $end = $startOfShiftToday->copy()->addDay();
            }

            return [$start, $end];
        }

        // Check if we are in yesterday's shift
        $yesterday = $now->copy()->subDay();
        $yesterdayConf = $this->hoursForDate($yesterday);
        if ($yesterdayConf && ! ($yesterdayConf['is_closed'] ?? false)) {
            $yStart = Carbon::parse($yesterday->toDateString().' '.($yesterdayConf['start_time'] ?? '00:00'));
            $yEnd = Carbon::parse($yesterday->toDateString().' '.($yesterdayConf['end_time'] ?? '23:59'));
            if ($yEnd->lte($yStart)) {
                $yEnd->addDay();
            }
            if ($now->gte($yStart) && $now->lt($yEnd)) {
                return [$yStart, $yEnd];
            }
        }

        // Check if we are in today's shift
        $todayConf = $this->hoursForDate($now);
        if ($todayConf && ! ($todayConf['is_closed'] ?? false)) {
            $tStart = Carbon::parse($now->toDateString().' '.($todayConf['start_time'] ?? '00:00'));
            $tEnd = Carbon::parse($now->toDateString().' '.($todayConf['end_time'] ?? '23:59'));
            if ($tEnd->lte($tStart)) {
                $tEnd->addDay();
            }
            if ($now->gte($tStart) && $now->lt($tEnd)) {
                return [$tStart, $tEnd];
            }
        }

        // Fallback: Default shift boundary calculation
        $defaultStartTime = '00:00';
        if ($todayConf && ! ($todayConf['is_closed'] ?? false)) {
            $defaultStartTime = $todayConf['start_time'] ?? '00:00';
        } else {
            $defaultStartTime = $this->day_start_time ?: '00:00';
        }

        $currentDate = $now->copy()->startOfDay();
        $startOfShiftToday = Carbon::parse($currentDate->toDateString().' '.$defaultStartTime);

        if ($now->lt($startOfShiftToday)) {
            $start = $startOfShiftToday->copy()->subDay();
            $end = $startOfShiftToday->copy();
        } else {
            $start = $startOfShiftToday->copy();
            $end = $startOfShiftToday->copy()->addDay();
        }

        return [$start, $end];
    }

    /**
     * Get the start and end datetimes for a specific business date.
     */
    public function getShiftRangeForBusinessDate(Carbon $businessDate): array
    {
        $dayOfWeek = $businessDate->dayOfWeek;
        $hours = $this->operation_hours;

        if (empty($hours)) {
            $dayStartTime = $this->day_start_time ?: '00:00';
            $start = Carbon::parse($businessDate->toDateString().' '.$dayStartTime);
            $end = $start->copy()->addDay();

            return [$start, $end];
        }

        $conf = $this->getOperationHoursForDay($dayOfWeek);
        if ($conf && ! ($conf['is_closed'] ?? false)) {
            $startTime = $conf['start_time'] ?? '00:00';
            $endTime = $conf['end_time'] ?? '23:59';

            $start = Carbon::parse($businessDate->toDateString().' '.$startTime);
            $end = Carbon::parse($businessDate->toDateString().' '.$endTime);
            if ($end->lte($start)) {
                $end->addDay();
            }

            return [$start, $end];
        }

        // Fallback for closed day or empty config
        $dayStartTime = $this->day_start_time ?: '00:00';
        $start = Carbon::parse($businessDate->toDateString().' '.$dayStartTime);
        $end = $start->copy()->addDay();

        return [$start, $end];
    }

    /**
     * Get the current business date string (Y-m-d).
     */
    public function getBusinessDate(?Carbon $date = null): string
    {
        $range = $this->getBusinessDateRange($date);

        return $range[0]->toDateString();
    }
}
