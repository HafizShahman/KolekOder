<?php

namespace App\Domain\Loyalty;

use DomainException;

/** A reward cannot be issued; the message is safe to show the customer. */
class RedemptionException extends DomainException
{
}
