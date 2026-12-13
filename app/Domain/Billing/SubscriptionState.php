<?php

namespace App\Domain\Billing;

use Carbon\CarbonInterface;

/** Where a shop stands with its plan today. */
final class SubscriptionState
{
    public const NONE = 'none';         // not on a plan yet: nothing enforced

    public const FREE = 'free';         // a plan with no price

    public const TRIAL = 'trial';

    public const ACTIVE = 'active';

    public const PAST_DUE = 'past_due'; // period over, in the grace days

    public const SUSPENDED = 'suspended';

    public function __construct(
        public readonly string $status,
        public readonly ?CarbonInterface $paidThrough = null,
        public readonly ?CarbonInterface $graceUntil = null,
        public readonly ?CarbonInterface $trialEndsAt = null,
    ) {}

    public function usable(): bool
    {
        return $this->status !== self::SUSPENDED;
    }

    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'paid_through' => $this->paidThrough?->toDateString(),
            'grace_until' => $this->graceUntil?->toDateString(),
            'trial_ends_at' => $this->trialEndsAt?->toDateString(),
        ];
    }
}
