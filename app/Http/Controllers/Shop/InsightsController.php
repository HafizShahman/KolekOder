<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Analytics\SalesInsights;
use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Shop › Insights and its CSV export. */
class InsightsController extends Controller
{
    public function __construct(private SalesInsights $insights) {}

    public function show(Request $request)
    {
        $shop = $request->user()->shop;
        $range = $this->range($request, $shop);

        return response()->json($this->insights->report($shop, $range));
    }

    /** Every completed order in the range, one row each. */
    public function export(Request $request): StreamedResponse
    {
        $shop = $request->user()->shop;
        $range = $this->range($request, $shop);
        [$from, $to] = $this->insights->bounds($shop, $range);

        $query = Order::with(['items.product:id,name', 'customer:id,name', 'table:id,label'])
            ->where('shop_id', $shop->id)->where('status', 'completed')
            ->whereBetween('business_date', [$from, $to])->orderBy('id');

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Order', 'Business date', 'Placed at', 'Type', 'Table', 'Customer', 'Items', 'Discount (RM)', 'Total (RM)', 'Payment', 'Paid at', 'Stamps']);
            $query->chunk(500, function ($orders) use ($out) {
                foreach ($orders as $o) {
                    $items = $o->items->map(fn ($i) => $i->quantity.'x '.($i->product?->name ?? 'Item').($i->variant ? " ({$i->variant})" : ''))->implode('; ');
                    fputcsv($out, [
                        $o->order_number, substr((string) $o->business_date, 0, 10), $o->created_at?->format('Y-m-d H:i'),
                        $o->fulfilment ?? $o->type, $this->safe($o->table?->label), $this->safe($o->customer?->name),
                        $this->safe($items), number_format((float) $o->discount_amount, 2, '.', ''), number_format((float) $o->total_amount, 2, '.', ''),
                        $o->payment_method ?? ($o->payment_status === 'paid' ? 'paid' : 'counter'), $o->paid_at?->format('Y-m-d H:i'), $o->stamps_awarded,
                    ]);
                }
            });
            fclose($out);
        }, "sales-{$from}-to-{$to}.csv", ['Content-Type' => 'text/csv']);
    }

    private function range(Request $request, $shop): string
    {
        $range = $request->validate(['range' => ['nullable', Rule::in(SalesInsights::RANGES)]])['range'] ?? '30d';
        abort_if($range === '12m' && ! $this->insights->full($shop), 403, '12-month insights are on the Pro and Business plans. Upgrade in Billing.');

        return $range;
    }

    /** Stop spreadsheet apps reading a cell as a formula. */
    private function safe(?string $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@'], true) ? "'".$value : $value;
    }
}
