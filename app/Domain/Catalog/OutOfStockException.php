<?php

namespace App\Domain\Catalog;

use DomainException;
use Illuminate\Http\JsonResponse;

/** An order asked for something that is sold out or short on stock. */
class OutOfStockException extends DomainException
{
    public function __construct(public readonly int $productId, string $message)
    {
        parent::__construct($message);
    }

    /** Rendered like a validation error so existing forms show it as one. */
    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'errors' => ['items' => [$this->getMessage()]],
            'product_id' => $this->productId,
        ], 422);
    }
}
