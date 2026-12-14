<?php

namespace App\Domain\Ordering;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** A table or pickup time the order cannot use. */
class OrderingException extends RuntimeException
{
    public function __construct(string $message, public string $field = 'pickup_at')
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'errors' => [$this->field => [$this->getMessage()]]], 422);
    }
}
