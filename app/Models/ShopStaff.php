<?php

namespace App\Models;

use App\Domain\Staff\ShopPermission;
use App\Domain\Staff\ShopRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShopStaff extends Model
{
    use HasFactory;

    public const ACTIVE = 'active';

    public const INVITED = 'invited';

    public const INACTIVE = 'inactive';

    protected $table = 'shop_staff';

    protected $fillable = ['shop_id', 'user_id', 'role', 'status', 'invite_token', 'invited_at', 'joined_at'];

    protected $hidden = ['invite_token'];

    protected $casts = [
        'role' => ShopRole::class,
        'invited_at' => 'datetime',
        'joined_at' => 'datetime',
    ];

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    public function can(ShopPermission $permission): bool
    {
        return $this->isActive() && $this->role->can($permission);
    }
}
