<?php

namespace App\Domain\Staff;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** A staff change that breaks a rule (seat limit, owner, email in use). */
class StaffException extends RuntimeException
{
    public function __construct(string $message, public string $field = 'email')
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'errors' => [$this->field => [$this->getMessage()]]], 422);
    }
}
