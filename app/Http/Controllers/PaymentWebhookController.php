<?php

namespace App\Http\Controllers;

use App\Domain\Payments\PaymentService;
use App\Models\Payment;
use Illuminate\Http\Request;

/** Billplz calling back (server to server) and customers returning from Billplz. */
class PaymentWebhookController extends Controller
{
    public function __construct(private PaymentService $payments) {}

    public function callback(Request $request, Payment $payment)
    {
        abort_unless($this->payments->handleCallback($payment, $request->all()), 403, 'Signature mismatch.');

        return response('OK');
    }

    public function return(Request $request, Payment $payment)
    {
        return redirect()->away($this->payments->handleReturn($payment, $request->query()));
    }
}
