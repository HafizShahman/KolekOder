<?php

namespace App\Models;

use App\Domain\Staff\ShopPermission;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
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
    ];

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
}
