<?php

namespace App\Jobs;

use App\Domain\Notifications\PushService;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** One push message to one user's browsers, off the request. */
class SendPush implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public function __construct(public int $userId, public string $kind, public array $message) {}

    public function handle(PushService $push): void
    {
        if ($user = User::find($this->userId)) {
            $push->send($user, $this->kind, $this->message);
        }
    }
}
