<?php

namespace App\Domain\Orders;

use App\Domain\Audit\Audit;
use App\Domain\Billing\SubscriptionService;
use App\Domain\Catalog\OutOfStockException;
use App\Domain\Catalog\StockService;
use App\Domain\Loyalty\StampService;
use App\Domain\Loyalty\VoucherService;
use App\Domain\Ordering\OrderingException;
use App\Domain\Ordering\PickupSlots;
use App\Domain\Ordering\TableService;
use App\Events\NewOrderReceived;
use App\Events\OrderStatusUpdated;
use App\Jobs\SendPush;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopPaymentAccount;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Placing orders and moving them through their statuses.
 *
 * Prices are always recalculated server-side from the shop's products.
 * Sold-out items are refused and tracked stock is taken off as orders are
 * placed, and put back when an order is cancelled.
 */
class OrderService
{
    public function __construct(
        private StampService $stamps,
        private StockService $stock,
        private PickupSlots $slots,
        private TableService $tables,
        private VoucherService $vouchers,
    ) {}

    /**
     * Take a voucher off the total, counting its use.
     *
     * @return array{total_amount: float, discount_amount: float, voucher_id: int|null}
     */
    private function applyVoucher(Shop $shop, ?string $code, float $subtotal): array
    {
        if (! $code) {
            return ['total_amount' => $subtotal, 'discount_amount' => 0, 'voucher_id' => null];
        }
        ['voucher' => $voucher, 'discount' => $discount] = $this->vouchers->quote($shop, $code, $subtotal, lock: true);
        $this->vouchers->redeem($voucher);

        return ['total_amount' => round($subtotal - $discount, 2), 'discount_amount' => $discount, 'voucher_id' => $voucher->id];
    }

    /**
     * An order keyed in by the shop at the counter.
     *
     * @param  array{items: array, customer_id?: int|null, notes?: string|null}  $data
     *
     * @throws ShopClosedException
     */
    public function placeShopOrder(Shop $shop, array $data, ?User $actor = null): Order
    {
        // Same rule as the public menu: no orders outside opening hours, except a pre-order for later.
        if ($shop->isClosed() && empty($data['pickup_at'])) {
            throw new ShopClosedException;
        }

        $order = DB::transaction(function () use ($shop, $data, $actor) {
            [$items, $totalAmount, $totalCups] = $this->priceItems($shop, $data['items'], onlyAvailable: false);
            $fulfilment = $this->fulfilment($shop, $data);

            $order = Order::create([
                'shop_id' => $shop->id,
                'customer_id' => $data['customer_id'] ?? null,
                'handled_by' => $actor?->id,
                ...$fulfilment,
                // Charged at the counter: paid now.
                ...(! empty($data['payment_method'])
                    ? ['payment_status' => 'paid', 'payment_method' => $data['payment_method'], 'paid_at' => now()]
                    : []),
                'type' => count($data['items']) > 1 ? 'bulk' : 'single',
                ...$this->applyVoucher($shop, $data['voucher_code'] ?? null, $totalAmount),
                'total_cups' => $totalCups,
                'status' => OrderStatus::Pending,
                'notes' => $data['notes'] ?? null,
            ]);

            // Shop orders store "no addons" as null (public orders use []).
            foreach ($items as $item) {
                $item['addons'] = $item['addons'] ?: null;
                $order->items()->create($item);
            }

            $this->stock->deduct($this->quantitiesOf($items));

            return $order;
        });

        broadcast(new NewOrderReceived($order))->toOthers();

        return $order;
    }

    /**
     * A QR order from the public menu, by a guest or a signed-in customer.
     *
     * @param  array{items: array, customer_name: string, customer_phone?: string|null}  $data
     *
     * @throws ShopClosedException
     */
    public function placePublicOrder(Shop $shop, array $data, ?User $user = null): Order
    {
        // A pre-order for a later pickup slot is allowed while the shop is closed.
        if ($shop->isClosed() && empty($data['pickup_at'])) {
            throw new ShopClosedException;
        }

        if (! app(SubscriptionService::class)->state($shop)->usable()) {
            throw ValidationException::withMessages(['shop' => "{$shop->shop_name} is not taking orders right now."]);
        }

        // Online payment holds the order from the shop until it is paid.
        $online = in_array($data['payment'] ?? 'counter', ['fpx', 'duitnow_qr'], true);
        $this->assertPaymentChoice($shop, $online);

        return DB::transaction(function () use ($shop, $data, $user, $online) {
            $fulfilment = $this->fulfilment($shop, $data);

            [$items, $totalAmount, $totalCups] = $this->priceItems($shop, $data['items'], onlyAvailable: true);

            // The customer comes from the auth token only, never the request body.
            $customerId = null;
            if ($user) {
                $customerId = Customer::firstOrCreate(
                    ['user_id' => $user->id, 'shop_id' => $shop->id],
                    ['name' => $data['customer_name'], 'phone' => $data['customer_phone'] ?? null]
                )->id;
            }

            $name = strip_tags((string) $data['customer_name']);
            $phone = strip_tags((string) ($data['customer_phone'] ?? ''));

            $order = Order::create([
                'shop_id' => $shop->id,
                'customer_id' => $customerId,
                ...$this->applyVoucher($shop, $data['voucher_code'] ?? null, $totalAmount),
                'total_cups' => $totalCups,
                'status' => OrderStatus::Pending,
                'tracking_token' => bin2hex(random_bytes(16)),
                ...$fulfilment,
                'notes' => "Public Order: {$name}".($phone ? " ({$phone})" : ''),
                'payment_status' => $online ? 'awaiting' : 'unpaid',
            ]);

            foreach ($items as $item) {
                $order->items()->create($item);
            }

            $this->stock->deduct($this->quantitiesOf($items));

            if (! $online) {
                broadcast(new NewOrderReceived($order->fresh(['shop', 'items.product', 'customer', 'table'])));
            }

            return $order;
        });
    }

    /**
     * Move an order to a new status and keep loyalty stamps in step.
     *
     * The order row is locked for the transaction so two concurrent updates
     * cannot both see a non-completed status and award stamps twice.
     * The first staff member to move the order becomes its handler.
     */
    public function changeStatus(Order $order, OrderStatus|string $status, ?User $actor = null): Order
    {
        $status = $status instanceof OrderStatus ? $status : OrderStatus::from($status);

        $from = null;
        DB::transaction(function () use ($order, $status, $actor, &$from) {
            $locked = Order::whereKey($order->getKey())->lockForUpdate()->first();
            $from = $locked->status;

            if ($from === $status) {
                return;
            }

            $attributes = ['status' => $status];
            // Stamp when the order first reached this status (kept if it goes back and forth).
            $column = $status->value.'_at';
            if ($status !== OrderStatus::Pending && $locked->{$column} === null) {
                $attributes[$column] = now();
            }
            if ($actor && $locked->handled_by === null) {
                $attributes['handled_by'] = $actor->id;
            }
            // Cancelling a paid order means the money goes back.
            if ($status === OrderStatus::Cancelled && $locked->payment_status === 'paid') {
                $attributes['payment_status'] = 'refunded';
                // Online: the shop sends the money back from Billplz or the bank (Billplz has no bill refund API).
                Payment::where('order_id', $locked->id)->where('status', 'paid')->update(['status' => 'refunded']);
            }
            $locked->update($attributes);
            $this->stamps->applyStatusTransition($locked, $from, $status);

            // Cancelling gives the stock and the voucher use back; re-opening takes them again.
            if ($status === OrderStatus::Cancelled) {
                $this->stock->restore($this->quantitiesOf($locked->items));
                $locked->voucher && $this->vouchers->release($locked->voucher);
            } elseif ($from === OrderStatus::Cancelled) {
                $this->stock->deduct($this->quantitiesOf($locked->items), strict: false);
                $locked->voucher?->increment('uses');
            }
        });

        $order->refresh();
        broadcast(new OrderStatusUpdated($order->fresh()));

        if ($status === OrderStatus::Cancelled && $from !== OrderStatus::Cancelled && ($actor || $order->payment_status === 'refunded')) {
            $number = '#'.Str::afterLast($order->order_number, '-').' · RM '.number_format((float) $order->total_amount, 2);
            $method = ['fpx' => 'FPX', 'duitnow_qr' => 'DuitNow QR', 'card' => 'Card', 'cash' => 'Cash', 'ewallet' => 'E-wallet'][$order->payment_method] ?? null;
            $order->payment_status === 'refunded'
                ? app(Audit::class)->record('refund order', $number.($method ? " · {$method}" : ''), $order->shop_id, $order, actor: $actor)
                : app(Audit::class)->record('cancelled order', $number, $order->shop_id, $order, actor: $actor);
        }

        if ($status === OrderStatus::Ready && $from !== OrderStatus::Ready) {
            $this->pushReady($order);
        }

        return $order;
    }

    /** Online needs the shop's Billplz account; counter needs the shop to allow it. */
    private function assertPaymentChoice(Shop $shop, bool $online): void
    {
        $hasOnline = ShopPaymentAccount::where('shop_id', $shop->id)->where('is_active', true)->exists();
        if ($online && ! $hasOnline) {
            throw ValidationException::withMessages(['payment' => 'This shop does not take online payment yet. Pay at the counter.']);
        }
        if (! $online && ! $shop->pay_at_counter && $hasOnline) {
            throw ValidationException::withMessages(['payment' => 'This shop takes online payment only.']);
        }
    }

    /** Push "your order is ready" to a signed-in customer's browsers. */
    private function pushReady(Order $order): void
    {
        $userId = $order->customer_id ? Customer::whereKey($order->customer_id)->value('user_id') : null;
        if (! $userId) {
            return;
        }
        // Read without loading relations on $order, which callers serialise.
        $shop = Shop::whereKey($order->shop_id)->first(['id', 'shop_name', 'initial']);
        $number = Str::afterLast($order->order_number, '-');

        SendPush::dispatch($userId, 'order_ready', [
            'title' => "Order #{$number} is ready",
            'body' => "Pick it up at the {$shop->shop_name} counter.",
            'url' => "/order/{$shop->initial}/status/{$order->id}",
            'tag' => "order-{$order->id}",
        ])->afterCommit();
    }

    /**
     * Archive the shop's finished (completed or cancelled) orders.
     * Active orders are never archived.
     */
    public function archiveFinished(Shop $shop): int
    {
        return Order::where('shop_id', $shop->id)
            ->where('is_archived', false)
            ->whereIn('status', OrderStatus::finishedValues())
            ->update(['is_archived' => true]);
    }

    /**
     * Link a recent guest order (placed while signed out) to a customer
     * account. Stamps are awarded straight away if it is already completed.
     *
     * @return array{order: Order, customer: Customer, stamps: int}|null null when
     *                                                                   the order is unknown, already claimed or older than 48 hours
     */
    public function claimGuestOrder(User $user, int $orderId, string $trackingToken): ?array
    {
        $order = Order::where('id', $orderId)
            ->where('tracking_token', $trackingToken)
            ->whereNull('customer_id')
            ->where('created_at', '>=', now()->subHours(48))
            ->first();

        if (! $order) {
            return null;
        }

        return DB::transaction(function () use ($user, $order) {
            $customer = Customer::firstOrCreate(
                ['user_id' => $user->id, 'shop_id' => $order->shop_id],
                ['name' => $user->name, 'phone' => null, 'collect_points' => 0]
            );

            $order->update(['customer_id' => $customer->id]);

            $stamps = 0;
            if ($order->status === OrderStatus::Completed) {
                $stamps = $this->stamps->awardOrder($order->fresh(['shop']), $customer);
            }

            return ['order' => $order->fresh(), 'customer' => $customer->fresh(), 'stamps' => $stamps];
        });
    }

    /**
     * Price each requested line from the shop's own products.
     *
     * @return array{0: list<array>, 1: float, 2: int} [item rows, total amount, total cups]
     *
     * @throws OutOfStockException
     */
    private function priceItems(Shop $shop, array $lines, bool $onlyAvailable): array
    {
        $rows = [];
        $totalAmount = 0.0;
        $totalCups = 0;

        foreach ($lines as $line) {
            $product = Product::with(['variants', 'addons'])
                ->where('id', $line['product_id'])
                ->where('shop_id', $shop->id)
                ->when($onlyAvailable, fn ($q) => $q->where('is_available', true))
                ->firstOrFail();

            $qty = (int) $line['quantity'];
            $this->stock->assertCanSell($product, $line['variant'] ?? null, $qty);
            $unitPrice = (float) $product->price;

            if (! empty($line['variant'])) {
                $variant = $product->variants->where('name', $line['variant'])->first();
                if ($variant) {
                    $unitPrice += (float) $variant->price_modifier;
                }
            }

            $addons = [];
            foreach ($line['addons'] ?? [] as $addonId) {
                $addon = $product->addons->find($addonId);
                if ($addon) {
                    $unitPrice += (float) $addon->price;
                    $addons[] = ['id' => $addon->id, 'name' => $addon->name, 'price' => $addon->price];
                }
            }

            $subtotal = $unitPrice * $qty;
            $totalAmount += $subtotal;
            $totalCups += $qty;

            // Strip any markup from the free-text note before storing it.
            $note = trim(strip_tags((string) ($line['note'] ?? '')));

            $rows[] = [
                'product_id' => $product->id,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'subtotal' => $subtotal,
                'variant' => $line['variant'] ?? null,
                'addons' => $addons,
                'note' => $note !== '' ? $note : null,
            ];
        }

        return [$rows, $totalAmount, $totalCups];
    }

    /**
     * Total quantity per product.
     *
     * @param  iterable<array|OrderItem>  $items
     * @return array<int, int>
     */
    private function quantitiesOf(iterable $items): array
    {
        $quantities = [];
        foreach ($items as $item) {
            $id = (int) $item['product_id'];
            $quantities[$id] = ($quantities[$id] ?? 0) + (int) $item['quantity'];
        }

        return $quantities;
    }

    /**
     * Dine-in (with a table) or takeaway (optionally for a later pickup slot).
     *
     * @param  array{fulfilment?: string|null, table_token?: string|null, table_id?: int|null, pickup_at?: string|null}  $data
     * @return array{fulfilment: string, table_id: int|null, pickup_at: Carbon|null}
     *
     * @throws OrderingException
     */
    private function fulfilment(Shop $shop, array $data): array
    {
        $hasTable = ! empty($data['table_token']) || ! empty($data['table_id']);
        $fulfilment = $data['fulfilment'] ?? ($hasTable ? 'dine_in' : 'takeaway');

        if ($fulfilment === 'dine_in') {
            if (! empty($data['pickup_at'])) {
                throw new OrderingException('A dine-in order cannot have a pickup time.');
            }
            // Counter orders may be dine-in without naming a table.
            $table = $hasTable ? $this->tables->resolve($shop, $data['table_token'] ?? null, $data['table_id'] ?? null) : null;

            return ['fulfilment' => 'dine_in', 'table_id' => $table?->id, 'pickup_at' => null];
        }

        $pickupAt = ! empty($data['pickup_at'])
            ? $this->slots->assertBookable($shop, Carbon::parse($data['pickup_at']))
            : null;

        return ['fulfilment' => 'takeaway', 'table_id' => null, 'pickup_at' => $pickupAt];
    }
}
