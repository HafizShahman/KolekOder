<?php

namespace App\Jobs;

use App\Domain\Notifications\PushService;
use App\Models\Customer;
use App\Models\Promo;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Tell a shop's members who opted in to promos about a new stamp promo. */
class SendPromoPush implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(public int $promoId) {}

    public function handle(PushService $push): void
    {
        $promo = Promo::with('shop:id,shop_name,initial')->find($this->promoId);
        if (! $promo || ! $promo->is_active || $promo->type === 'voucher' || ! $push->enabled()) {
            return;
        }

        $message = [
            'title' => "{$promo->shop->shop_name}: {$promo->name}",
            'body' => $promo->description ?: 'Tap to see the menu.',
            'url' => "/order/{$promo->shop->initial}",
            'tag' => "promo-{$promo->id}",
        ];

        $userIds = Customer::where('shop_id', $promo->shop_id)->whereNotNull('user_id')->pluck('user_id');
        User::whereIn('id', $userIds)->whereHas('pushSubscriptions')->with('pushSubscriptions')
            ->chunkById(100, fn ($users) => $users->each(fn (User $u) => $push->send($u, 'promos', $message)));
    }
}
