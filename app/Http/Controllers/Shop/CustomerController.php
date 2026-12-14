<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Loyalty\CustomerDirectory;
use App\Domain\Loyalty\PromoEngine;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\AdjustStampsRequest;
use App\Http\Requests\Shop\StoreCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerController extends Controller
{
    public function apiIndex(Request $request, CustomerDirectory $directory)
    {
        $shop = $request->user()->shop;
        $customers = $directory->search($shop, $request->input('search') ?: null, 15, $request->input('visited') ?: null);

        return response()->json([
            'customers' => $customers->through(fn ($c) => new CustomerResource($c)),
            'favorites' => $directory->favouriteItems($shop, collect($customers->items())->pluck('id')),
            'summary' => $directory->summary($shop),
        ]);
    }

    public function apiStore(StoreCustomerRequest $request, CustomerDirectory $directory)
    {
        $customer = $directory->add($request->user()->shop, $request->validated());

        return response()->json([
            'message' => 'Customer added successfully!',
            'customer' => new CustomerResource($customer),
        ], 201);
    }

    /** Shop › Customers › one customer: totals and stamp history. */
    public function show(Customer $customer, CustomerDirectory $directory, PromoEngine $engine)
    {
        $this->authorize('view', $customer);
        ['tier' => $tier, 'next' => $next, 'yearly' => $yearly] = $engine->tierProgress($customer);

        return response()->json([
            'customer' => new CustomerResource($directory->detail($customer)),
            'history' => $directory->history($customer),
            'tier' => $tier ? ['name' => $tier->name, 'multiplier' => $tier->multiplier, 'perks' => $tier->perks] : null,
            'next_tier' => $next ? ['name' => $next->name, 'stamps_to_go' => $next->min_stamps - $yearly] : null,
            'yearly_stamps' => $yearly,
        ]);
    }

    public function update(StoreCustomerRequest $request, Customer $customer, CustomerDirectory $directory)
    {
        $this->authorize('update', $customer);
        $customer->update($request->validated());

        return response()->json(['customer' => new CustomerResource($directory->detail($customer))]);
    }

    /** Add or remove stamps by hand, with a reason. */
    public function adjust(AdjustStampsRequest $request, Customer $customer, CustomerDirectory $directory)
    {
        $this->authorize('update', $customer);
        $directory->adjust($customer, (int) $request->validated('amount'), $request->validated('reason'), $request->user());

        return response()->json([
            'customer' => new CustomerResource($directory->detail($customer)),
            'history' => $directory->history($customer),
        ]);
    }

    /** CSV of the (filtered) customer list. */
    public function export(Request $request, CustomerDirectory $directory): StreamedResponse
    {
        $query = $directory->query($request->user()->shop, $request->input('search') ?: null, $request->input('visited') ?: null)->orderBy('name');

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Name', 'Phone', 'Stamps', 'Visits', 'Spent (RM)', 'Last visit', 'Member since']);
            $query->chunk(500, function ($customers) use ($out) {
                foreach ($customers as $c) {
                    fputcsv($out, [
                        $this->safe($c->name), $this->safe($c->phone), $c->collect_points, $c->visits,
                        number_format((float) $c->total_spent, 2, '.', ''), $c->last_visit_at ? substr($c->last_visit_at, 0, 10) : '',
                        $c->created_at?->toDateString(),
                    ]);
                }
            });
            fclose($out);
        }, 'customers-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    /** Stop spreadsheet apps reading a cell as a formula. */
    private function safe(?string $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@'], true) ? "'".$value : $value;
    }
}
