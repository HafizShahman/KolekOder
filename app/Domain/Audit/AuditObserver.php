<?php

namespace App\Domain\Audit;

use App\Models\Product;
use App\Models\Promo;
use App\Models\ShopStaff;
use Illuminate\Database\Eloquent\Model;

/** Logs catalog, promo and staff changes wherever they are made from. */
class AuditObserver
{
    public function __construct(private Audit $audit) {}

    public function created(Model $model): void
    {
        match (true) {
            $model instanceof Product => $this->audit->record('created item', "{$model->name} · ".$this->rm($model->price), $model->shop_id, $model),
            $model instanceof Promo => $this->audit->record('created promo', $this->promo($model), $model->shop_id, $model),
            $model instanceof ShopStaff && $model->role?->value !== 'owner' => $this->audit->record('invited staff', ($model->user?->name ?? 'Staff')." ({$model->role->label()})", $model->shop_id, $model),
            default => null,
        };
    }

    public function updated(Model $model): void
    {
        if ($model instanceof Product) {
            $this->product($model);
        } elseif ($model instanceof Promo) {
            $changes = array_values(array_diff(array_keys($model->getChanges()), ['updated_at', 'uses']));
            if ($changes === ['is_active']) {
                $this->audit->record('updated promo', "{$model->name}: ".($model->is_active ? 'turned on' : 'turned off'), $model->shop_id, $model);
            } elseif ($changes) {
                $this->audit->record('updated promo', $this->promo($model), $model->shop_id, $model, ['fields' => $changes]);
            }
        } elseif ($model instanceof ShopStaff) {
            $name = $model->user?->name ?? 'Staff';
            if ($model->wasChanged('role')) {
                $old = $model->getOriginal('role');
                $old = is_object($old) ? $old->label() : ucfirst((string) $old);
                $this->audit->record('updated staff', "{$name}: {$old} → {$model->role->label()}", $model->shop_id, $model);
            }
            if ($model->wasChanged('status') && in_array(ShopStaff::INACTIVE, [$model->status, $model->getOriginal('status')], true)) {
                $this->audit->record('updated staff', "{$name}: access ".($model->status === ShopStaff::INACTIVE ? 'turned off' : 'turned back on'), $model->shop_id, $model);
            }
        }
    }

    public function deleted(Model $model): void
    {
        match (true) {
            $model instanceof Product => $this->audit->record('deleted item', $model->name, $model->shop_id, $model),
            $model instanceof Promo => $this->audit->record('deleted promo', $model->name, $model->shop_id, $model),
            $model instanceof ShopStaff => $this->audit->record('removed staff', 'Removed: '.($model->user?->name ?? 'Staff')." ({$model->role->label()})", $model->shop_id, $model),
            default => null,
        };
    }

    private function product(Product $p): void
    {
        $parts = [];
        if ($p->wasChanged('price')) {
            $parts[] = 'price '.$this->rm($p->getOriginal('price')).' → '.$this->rm($p->price);
        }
        if ($p->wasChanged('is_available') || $p->wasChanged('is_sold_out')) {
            $before = $p->getOriginal('is_available') && ! $p->getOriginal('is_sold_out');
            $after = $p->is_available && ! $p->is_sold_out;
            if ($before !== $after) {
                $parts[] = $after ? 'sold out → on menu' : 'on menu → sold out';
            }
        }
        if ($p->wasChanged('stock_qty')) {
            $parts[] = 'stock '.($p->getOriginal('stock_qty') ?? 'not tracked').' → '.($p->stock_qty ?? 'not tracked');
        }
        if ($p->wasChanged('name')) {
            $parts[] = 'renamed from '.$p->getOriginal('name');
        }
        if ($parts) {
            $this->audit->record('updated item', "{$p->name}: ".implode(', ', $parts), $p->shop_id, $p);
        }
    }

    private function promo(Promo $p): string
    {
        $what = match ($p->type) {
            'multiplier' => rtrim(rtrim(number_format((float) $p->multiplier, 1), '0'), '.').'× stamps',
            'voucher' => 'Code '.$p->code,
            default => $p->name,
        };
        $when = $p->starts_at || $p->ends_at
            ? ', '.($p->starts_at?->format('j M') ?? 'now').'–'.($p->ends_at?->format('j M') ?? 'open')
            : '';

        return $what === $p->name ? $p->name.$when : "{$p->name} · {$what}{$when}";
    }

    private function rm(mixed $v): string
    {
        return 'RM '.number_format((float) $v, 2);
    }
}
