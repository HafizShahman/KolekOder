<?php

namespace App\Models;

use App\Domain\Staff\ShopPermission;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'birthday',
        'phone',
        'notification_prefs',
    ];

    /** What a customer hears about by push. Promos are opt-in. */
    public const NOTIFICATION_DEFAULTS = ['order_ready' => true, 'rewards' => true, 'promos' => false];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'birthday' => 'date:Y-m-d',
            'notification_prefs' => 'array',
        ];
    }

    /**
     * The shop this user works at (owner or active staff), through their
     * shop_staff membership. Inactive or invited members have no shop.
     */
    public function shop(): HasOneThrough
    {
        return $this->hasOneThrough(Shop::class, ShopStaff::class, 'user_id', 'id', 'id', 'shop_id')
            ->where('shop_staff.status', ShopStaff::ACTIVE);
    }

    /** The shop this user owns (shops.user_id). */
    public function ownedShop(): HasOne
    {
        return $this->hasOne(Shop::class);
    }

    /** This user's staff membership, whatever its status. */
    public function membership(): HasOne
    {
        return $this->hasOne(ShopStaff::class);
    }

    /** Whether this user's active shop role allows the permission. */
    public function canInShop(ShopPermission $permission): bool
    {
        return (bool) $this->membership?->can($permission);
    }

    public function isShop(): bool
    {
        return $this->role === 'shop';
    }

    public function isCustomer(): bool
    {
        return $this->role === 'customer';
    }

    public function isSystemOwner(): bool
    {
        return $this->role === 'system_owner';
    }

    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    /** @return array{order_ready: bool, rewards: bool, promos: bool} */
    public function notificationPrefs(): array
    {
        return array_merge(self::NOTIFICATION_DEFAULTS, array_intersect_key($this->notification_prefs ?? [], self::NOTIFICATION_DEFAULTS));
    }

    public function wantsPush(string $kind): bool
    {
        return (bool) ($this->notificationPrefs()[$kind] ?? false);
    }
}
