<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['shop_id', 'actor_id', 'actor_name', 'actor_role', 'on_behalf_of', 'action', 'summary', 'subject_type', 'subject_id', 'meta', 'ip'];

    protected $casts = ['meta' => 'array'];

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
