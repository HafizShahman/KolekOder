<?php

namespace App\Domain\Orders;

use DomainException;

class ShopClosedException extends DomainException
{
    public function __construct()
    {
        parent::__construct('The shop is currently closed.');
    }
}
