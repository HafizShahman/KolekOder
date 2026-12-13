<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Loyalty\CustomerDirectory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\StoreCustomerRequest;
use App\Http\Resources\CustomerResource;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function apiIndex(Request $request, CustomerDirectory $directory)
    {
        $shop = $request->user()->shop;
        $customers = $directory->search($shop, $request->input('search') ?: null);

        return response()->json([
            'customers' => $customers->through(fn ($c) => new CustomerResource($c)),
            'favorites' => $directory->favouriteItems($shop, collect($customers->items())->pluck('id')),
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
}
