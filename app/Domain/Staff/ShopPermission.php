<?php

namespace App\Domain\Staff;

/** What a shop role may do (the "What each role can do" table). */
enum ShopPermission: string
{
    case TakeOrders = 'take_orders';
    case CancelOrders = 'cancel_orders';
    case ManageCatalog = 'manage_catalog';
    case MarkSoldOut = 'mark_sold_out';
    case Redeem = 'redeem';
    case AdjustStamps = 'adjust_stamps';
    case ManageLoyalty = 'manage_loyalty';
    case ViewInsights = 'view_insights';
    case ManageShop = 'manage_shop';

    public function label(): string
    {
        return match ($this) {
            self::TakeOrders => 'Take & update orders',
            self::CancelOrders => 'Refund / cancel paid orders',
            self::ManageCatalog => 'Edit catalog, prices & stock',
            self::MarkSoldOut => 'Mark items sold out',
            self::Redeem => 'Redeem rewards',
            self::AdjustStamps => 'Adjust customer stamps',
            self::ManageLoyalty => 'Loyalty, promos & vouchers',
            self::ViewInsights => 'View insights & export',
            self::ManageShop => 'Staff, billing & settings',
        };
    }
}
