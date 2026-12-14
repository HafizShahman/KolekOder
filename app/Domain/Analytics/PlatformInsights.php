<?php

namespace App\Domain\Analytics;

use App\Domain\Billing\SubscriptionService;
use App\Domain\Billing\SubscriptionState;
use App\Domain\Staff\StaffService;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Shop;
use App\Models\ShopSubscription;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Admin › Platform overview, Tenants and Tenant detail (Design A).
 *
 * MRR is the monthly price of every shop on a paid plan that is paying
 * (active or in grace); shops on trial are counted apart. GMV is completed
 * order value over the last 30 days.
 */
class PlatformInsights
{
    public const TYPE_LABELS = [
        'food_beverage' => 'Food & beverage',
        'bakery_cafe' => 'Bakery & café',
        'retail' => 'Retail & minimart',
        'services' => 'Services (laundry, salon)',
        'other' => 'Other',
    ];

    public function __construct(private SubscriptionService $subscriptions) {}

    public function overview(): array
    {
        $shops = Shop::with('plan')->get();
        $states = $shops->mapWithKeys(fn (Shop $s) => [$s->id => $this->subscriptions->state($s)]);
        $since = now()->subDays(30);
        $orders = Order::where('created_at', '>=', $since);

        $paying = $shops->filter(fn ($s) => in_array($states[$s->id]->status, [SubscriptionState::ACTIVE, SubscriptionState::PAST_DUE], true));
        $active = $shops->filter(fn ($s) => $s->is_active && $states[$s->id]->status !== SubscriptionState::SUSPENDED);

        return [
            'kpis' => [
                'active_shops' => $active->count(),
                'new_this_month' => $shops->filter(fn ($s) => $s->created_at?->gte(now()->startOfMonth()))->count(),
                'on_trial' => $states->filter(fn ($st) => $st->status === SubscriptionState::TRIAL)->count(),
                'mrr' => round($paying->sum(fn ($s) => (float) $s->plan->price), 2),
                'orders_30d' => (clone $orders)->count(),
                'gmv_30d' => round((float) (clone $orders)->where('status', 'completed')->sum('total_amount'), 2),
                'overdue' => $states->filter(fn ($st) => $st->status === SubscriptionState::PAST_DUE)->count(),
                'suspended' => $states->filter(fn ($st) => $st->status === SubscriptionState::SUSPENDED)->count(),
            ],
            'mrr_series' => $this->mrrSeries(),
            'needs_attention' => $this->attention($shops, $states),
            'new_shops' => $shops->sortByDesc('created_at')->take(5)->values()->map(fn ($s) => [
                'id' => $s->id, 'name' => $s->shop_name, 'type' => $this->type($s), 'plan' => $s->plan?->name,
                'billing' => $states[$s->id]->status, 'joined' => $s->created_at,
            ]),
            'by_type' => collect(self::TYPE_LABELS)->map(fn ($label, $key) => ['type' => $key, 'label' => $label, 'count' => $shops->where('business_type', $key)->count()])
                ->push(['type' => null, 'label' => 'Not set', 'count' => $shops->whereNull('business_type')->count()])
                ->filter(fn ($r) => $r['count'] > 0)->sortByDesc('count')->values(),
        ];
    }

    /** Paid subscription value per month, last 12 months (what shops paid for each month). */
    private function mrrSeries(): array
    {
        $subs = ShopSubscription::whereNotNull('valid_until')->where('valid_until', '>=', now()->subMonths(12)->startOfMonth())->get(['shop_id', 'amount', 'payment_date', 'valid_until', 'created_at']);
        $out = [];
        for ($m = CarbonImmutable::now()->subMonths(11)->startOfMonth(); $m->lte(now()); $m = $m->addMonth()) {
            $point = $m->endOfMonth()->min(CarbonImmutable::today());
            $value = $subs->filter(fn ($s) => ($s->payment_date ?? $s->created_at)->lte($point) && $s->valid_until->gte($point))
                ->groupBy('shop_id')->sum(fn ($g) => (float) $g->sortByDesc('valid_until')->first()->amount);
            $out[] = ['month' => $m->format('Y-m'), 'mrr' => round($value, 2)];
        }

        return $out;
    }

    private function attention(Collection $shops, Collection $states): array
    {
        $out = [];
        $recent = Order::where('created_at', '>=', now()->subDays(14))->distinct()->pluck('shop_id')->flip();
        $before = Order::where('created_at', '<', now()->subDays(14))->distinct()->pluck('shop_id')->flip();

        foreach ($shops as $s) {
            $st = $states[$s->id];
            $row = ['id' => $s->id, 'name' => $s->shop_name];
            if ($st->status === SubscriptionState::PAST_DUE) {
                $days = (int) ($st->paidThrough ?? $st->trialEndsAt)?->diffInDays(today());
                $out[] = $row + ['status' => 'past_due', 'reason' => "Invoice overdue {$days} days · grace ends ".$st->graceUntil->format('j M')];
            } elseif ($st->status === SubscriptionState::SUSPENDED) {
                $out[] = $row + ['status' => 'suspended', 'reason' => 'Suspended since '.$st->graceUntil?->copy()->addDay()->format('j M').' · unpaid'];
            } elseif ($st->status === SubscriptionState::TRIAL && $st->trialEndsAt->lte(today()->addDays(7))) {
                $out[] = $row + ['status' => 'trial', 'reason' => 'Trial ends '.$st->trialEndsAt->format('j M')];
            } elseif ($s->is_active && isset($before[$s->id]) && ! isset($recent[$s->id])) {
                $out[] = $row + ['status' => 'churn', 'reason' => 'No orders in 14 days · churn risk'];
            }
        }
        $rank = ['past_due' => 0, 'suspended' => 1, 'trial' => 2, 'churn' => 3];
        usort($out, fn ($a, $b) => $rank[$a['status']] <=> $rank[$b['status']]);

        return array_slice($out, 0, 20);
    }

    /** @param array{search?: ?string, plan?: ?string, billing?: ?string} $filters */
    public function tenants(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        $page = $this->tenantQuery($filters)->paginate($perPage)->withQueryString();
        $page->setCollection($this->rows($page->getCollection()));

        return $page;
    }

    /** Every matching shop, for CSV. */
    public function allTenants(array $filters): Collection
    {
        return $this->rows($this->tenantQuery($filters)->get());
    }

    private function tenantQuery(array $filters): Builder
    {
        $q = Shop::with(['user', 'plan'])
            ->withCount(['orders as orders_30d' => fn ($q) => $q->where('created_at', '>=', now()->subDays(30))])
            ->when($filters['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q
                ->where('shop_name', 'like', '%'.addcslashes($s, '%_').'%')
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%'.addcslashes($s, '%_').'%')->orWhere('email', 'like', '%'.addcslashes($s, '%_').'%'))))
            ->when($filters['plan'] ?? null, fn ($q, $p) => $p === 'none' ? $q->whereNull('plan_id') : $q->where('plan_id', $p))
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('business_type', $t))
            ->latest();

        // Billing state is worked out per shop, so this filter runs on the matching ids.
        if ($billing = $filters['billing'] ?? null) {
            $ids = (clone $q)->get()->filter(fn (Shop $s) => $this->subscriptions->state($s)->status === $billing)->pluck('id');
            $q->whereIn('id', $ids);
        }

        return $q;
    }

    private function rows(Collection $shops): Collection
    {
        return $shops->map(function (Shop $s) {
            $st = $this->subscriptions->state($s);

            return [
                'id' => $s->id,
                'name' => $s->shop_name,
                'initial' => $s->initial,
                'owner' => $s->user ? ['name' => $s->user->name, 'email' => $s->user->email] : null,
                'type' => $this->type($s),
                'business_type' => $s->business_type,
                'plan' => $s->plan ? ['id' => $s->plan->id, 'name' => $s->plan->name, 'price' => (float) $s->plan->price] : null,
                'billing' => $st->toArray(),
                'renews' => $this->renews($st),
                'orders_30d' => (int) $s->orders_30d,
                'is_active' => (bool) $s->is_active,
                'joined' => $s->created_at,
            ];
        });
    }

    public function tenant(Shop $shop): array
    {
        $shop->load(['user', 'plan']);
        $st = $this->subscriptions->state($shop);
        $now = Order::where('shop_id', $shop->id)->where('created_at', '>=', now()->subDays(30));
        $prev = Order::where('shop_id', $shop->id)->whereBetween('created_at', [now()->subDays(60), now()->subDays(30)]);
        $lastPaid = $shop->invoices()->where('status', Invoice::PAID)->latest('paid_at')->first();
        $online = $lastPaid ? Payment::where('invoice_id', $lastPaid->id)->where('status', 'paid')->value('method') : null;
        $usage = $this->subscriptions->usage($shop);

        return [
            'shop' => [
                'id' => $shop->id, 'name' => $shop->shop_name, 'initial' => $shop->initial, 'type' => $this->type($shop),
                'business_type' => $shop->business_type, 'is_active' => (bool) $shop->is_active, 'joined' => $shop->created_at,
                'owner' => $shop->user ? ['id' => $shop->user->id, 'name' => $shop->user->name, 'email' => $shop->user->email] : null,
                'phone' => $shop->phone, 'address' => $shop->shop_address,
            ],
            'stats' => [
                'orders_30d' => (clone $now)->count(),
                'orders_prev_30d' => (clone $prev)->count(),
                'gmv_30d' => round((float) (clone $now)->where('status', 'completed')->sum('total_amount'), 2),
                'staff' => $usage['staff_seats'] ?? null,
                'staff_limit' => app(StaffService::class)->seatLimit($shop),
                'members' => $shop->customers()->count(),
            ],
            'plan' => $shop->plan ? ['id' => $shop->plan->id, 'name' => $shop->plan->name, 'price' => (float) $shop->plan->price] : null,
            'billing' => $st->toArray() + [
                'last_paid' => $lastPaid?->paid_at,
                'method' => $lastPaid ? ($online ? 'Billplz · '.strtoupper($online === 'duitnow_qr' ? 'DuitNow' : $online) : 'Marked paid') : null,
                'grace_extended_until' => $shop->grace_extended_until?->toDateString(),
            ],
            'invoices' => $shop->invoices()->orderByDesc('issued_at')->take(12)->get(['id', 'number', 'amount', 'status', 'issued_at', 'due_at', 'paid_at']),
            'activity' => AuditLog::where('shop_id', $shop->id)->orderByDesc('id')->take(6)->get(['id', 'action', 'summary', 'actor_name', 'created_at']),
        ];
    }

    private function type(Shop $s): ?string
    {
        return self::TYPE_LABELS[$s->business_type] ?? null;
    }

    private function renews(SubscriptionState $st): ?array
    {
        return match ($st->status) {
            SubscriptionState::TRIAL => ['label' => 'Trial ends', 'date' => $st->trialEndsAt?->toDateString()],
            SubscriptionState::ACTIVE => ['label' => 'Renews', 'date' => $st->paidThrough?->copy()->addDay()->toDateString()],
            SubscriptionState::PAST_DUE => ['label' => 'Was due', 'date' => ($st->paidThrough ?? $st->trialEndsAt)?->copy()->addDay()->toDateString()],
            default => null,
        };
    }
}
