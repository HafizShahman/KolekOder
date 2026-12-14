<?php

namespace App\Domain\Payments;

/** An online payment provider (Billplz today). */
interface PaymentGateway
{
    /**
     * @param  array{amount: float, name: string, email?: ?string, mobile?: ?string, description: string, reference: string, callback_url: string, redirect_url: string, bank_code?: ?string}  $bill
     */
    public function createBill(GatewayCredentials $credentials, array $bill): GatewayBill;

    public function getBill(GatewayCredentials $credentials, string $ref): GatewayBill;

    public function deleteBill(GatewayCredentials $credentials, string $ref): void;

    /** Is the collection reachable with these keys? */
    public function verify(GatewayCredentials $credentials): bool;

    /** Check the signature on a callback (POST body) or a return (the billplz[...] query). */
    public function signatureValid(GatewayCredentials $credentials, array $params): bool;
}
