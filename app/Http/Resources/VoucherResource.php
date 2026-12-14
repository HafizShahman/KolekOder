<?php

namespace App\Http\Resources;

/** The voucher used on an order: just enough for a receipt. */
class VoucherResource extends ModelResource
{
    protected array $fields = ['id', 'name', 'code'];
}
