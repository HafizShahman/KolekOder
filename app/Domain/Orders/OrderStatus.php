<?php

namespace App\Domain\Orders;

/**
 * Where an order is in its life: placed → being made → ready for pickup →
 * handed over. Cancelled can happen from any open state.
 */
enum OrderStatus: string
{
    case Pending = 'pending';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** The next step on the barista's queue (KDS "advance"), or null when finished. */
    public function next(): ?self
    {
        return match ($this) {
            self::Pending => self::Preparing,
            self::Preparing => self::Ready,
            self::Ready => self::Completed,
            self::Completed, self::Cancelled => null,
        };
    }

    /** Finished orders can be archived; open ones never are. */
    public function isFinished(): bool
    {
        return $this === self::Completed || $this === self::Cancelled;
    }

    /** Statuses that can be archived. @return list<string> */
    public static function finishedValues(): array
    {
        return [self::Completed->value, self::Cancelled->value];
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'New',
            self::Preparing => 'Preparing',
            self::Ready => 'Ready',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }
}
