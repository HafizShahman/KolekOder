<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A shop promotion. Stamp promos (multiplier, bonus, birthday, first_order)
 * change the stamps a completed order earns; a voucher is a code that takes
 * money off an order.
 */
class Promo extends Model
{
    public const TYPES = ['multiplier', 'bonus', 'birthday', 'first_order', 'voucher'];

    protected $attributes = ['is_active' => true, 'uses' => 0];

    protected $fillable = [
        'shop_id', 'name', 'type', 'description', 'multiplier', 'bonus_stamps', 'weekdays', 'code', 'discount_type',
        'discount_value', 'min_spend', 'max_uses', 'starts_at', 'ends_at', 'is_active',
    ];

    protected $casts = [
        'multiplier' => 'float',
        'bonus_stamps' => 'integer',
        'weekdays' => 'array',
        'discount_value' => 'decimal:2',
        'min_spend' => 'decimal:2',
        'max_uses' => 'integer',
        'uses' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class);
    }

    /** scheduled | running | ended | off */
    public function stateAt(?Carbon $at = null): string
    {
        $at ??= now();
        if (! $this->is_active) {
            return 'off';
        }
        if ($this->ends_at && $this->ends_at->lt($at)) {
            return 'ended';
        }
        if ($this->type === 'voucher' && $this->max_uses !== null && $this->uses >= $this->max_uses) {
            return 'ended';
        }
        if ($this->starts_at && $this->starts_at->gt($at)) {
            return 'scheduled';
        }

        return 'running';
    }

    public function runsOn(Carbon $at): bool
    {
        return $this->stateAt($at) === 'running'
            && (empty($this->weekdays) || in_array($at->isoWeekday(), $this->weekdays, true));
    }
}
