<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Analytics\PlatformInsights;
use App\Domain\Billing\SubscriptionService;
use App\Domain\Billing\SubscriptionState;
use App\Domain\Notifications\ClientEmailService;
use App\Http\Controllers\Controller;
use App\Models\Shop;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Admin › Platform overview, Tenants (list, CSV) and Tenant detail. */
class PlatformController extends Controller
{
    public function __construct(private PlatformInsights $insights) {}

    public function overview()
    {
        return response()->json($this->insights->overview());
    }

    public function tenants(Request $request)
    {
        $page = $this->insights->tenants($this->filters($request), min(100, (int) $request->input('per_page', 25)));

        return response()->json(['tenants' => $page, 'types' => PlatformInsights::TYPE_LABELS]);
    }

    public function export(Request $request): StreamedResponse
    {
        $rows = $this->insights->allTenants($this->filters($request));

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Shop', 'Owner', 'Email', 'Type', 'Plan', 'Billing', 'Renews', 'Orders (30d)', 'Joined']);
            foreach ($rows as $r) {
                fputcsv($out, array_map(fn ($v) => $this->safe((string) $v), [
                    $r['name'], $r['owner']['name'] ?? '', $r['owner']['email'] ?? '', $r['type'] ?? '', $r['plan']['name'] ?? '',
                    $r['billing']['status'], $r['renews']['date'] ?? '', $r['orders_30d'], $r['joined']?->toDateString(),
                ]));
            }
            fclose($out);
        }, 'tenants-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function show(Shop $shop)
    {
        return response()->json($this->insights->tenant($shop));
    }

    public function extendGrace(Request $request, Shop $shop, SubscriptionService $subscriptions)
    {
        $days = $request->validate(['days' => 'required|integer|min:1|max:60'])['days'];
        $state = $subscriptions->extendGrace($shop, $days);

        return response()->json(['message' => 'Grace extended until '.$state->graceUntil?->format('j M Y').'.', 'billing' => $state->toArray()]);
    }

    public function remind(Shop $shop, SubscriptionService $subscriptions)
    {
        $invoice = $subscriptions->sendReminder($shop);

        return response()->json(['message' => "Reminder for {$invoice->number} sent to the owner."]);
    }

    /** Hand-sent welcome or reminder to the shop owner. */
    public function sendEmail(Request $request, Shop $shop, ClientEmailService $emails)
    {
        $type = $request->validate(['type' => ['required', Rule::in(ClientEmailService::TYPES)]])['type'];
        $emails->send($shop, $type, 'manual', $request->user());

        return response()->json(['message' => 'Email sent to '.$shop->user->email.'.', 'emails' => $emails->history($shop)]);
    }

    public function emails(Shop $shop, ClientEmailService $emails)
    {
        return response()->json(['emails' => $emails->history($shop)]);
    }

    public function setType(Request $request, Shop $shop)
    {
        $shop->update($request->validate(['business_type' => ['nullable', Rule::in(Shop::BUSINESS_TYPES)]]));

        return response()->json(['message' => 'Shop type saved.', 'business_type' => $shop->business_type]);
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'search' => 'nullable|string|max:100',
            'plan' => 'nullable|string|max:20',
            'type' => ['nullable', Rule::in(Shop::BUSINESS_TYPES)],
            'billing' => ['nullable', Rule::in([SubscriptionState::NONE, SubscriptionState::FREE, SubscriptionState::TRIAL, SubscriptionState::ACTIVE, SubscriptionState::PAST_DUE, SubscriptionState::SUSPENDED])],
        ]);
    }

    /** Stop spreadsheet apps reading a cell as a formula. */
    private function safe(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@'], true) ? "'".$value : $value;
    }
}
