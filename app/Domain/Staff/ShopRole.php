<?php

namespace App\Domain\Staff;

enum ShopRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Cashier = 'cashier';
    case Kitchen = 'kitchen';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** @return list<ShopPermission> */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => ShopPermission::cases(),
            self::Manager => [
                ShopPermission::TakeOrders, ShopPermission::CancelOrders, ShopPermission::ManageCatalog,
                ShopPermission::MarkSoldOut, ShopPermission::Redeem, ShopPermission::AdjustStamps, ShopPermission::ManageLoyalty, ShopPermission::ViewInsights,
            ],
            self::Cashier => [ShopPermission::TakeOrders, ShopPermission::MarkSoldOut, ShopPermission::Redeem],
            self::Kitchen => [ShopPermission::TakeOrders, ShopPermission::MarkSoldOut],
        };
    }

    public function can(ShopPermission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /** Roles an owner can give to staff (owner is not assignable). */
    public static function assignable(): array
    {
        return [self::Manager, self::Cashier, self::Kitchen];
    }

    /** The permission matrix for the Staff screen. */
    public static function matrix(): array
    {
        return array_map(fn (ShopPermission $p) => [
            'key' => $p->value,
            'label' => $p->label(),
            'roles' => array_values(array_map(fn (self $r) => $r->value, array_filter(self::cases(), fn (self $r) => $r->can($p)))),
        ], ShopPermission::cases());
    }
}
