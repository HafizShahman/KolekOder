<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One welcome or reminder email sent to a shop owner. */
class ClientEmail extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['shop_id', 'type', 'trigger', 'sent_by'];

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
