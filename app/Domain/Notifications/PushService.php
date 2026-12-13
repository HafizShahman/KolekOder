<?php

namespace App\Domain\Notifications;

use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Browser push: keeps each user's subscriptions and sends them a small JSON
 * message ({title, body, url, tag}) that the service worker shows. Off when
 * no VAPID keys are configured.
 */
class PushService
{
    public function enabled(): bool
    {
        return filled(config('webpush.public_key')) && filled(config('webpush.private_key'));
    }

    public function publicKey(): ?string
    {
        return config('webpush.public_key');
    }

    /** @param array{endpoint: string, keys: array{p256dh: string, auth: string}} $data */
    public function subscribe(User $user, array $data, ?string $userAgent = null): PushSubscription
    {
        return PushSubscription::updateOrCreate(
            ['endpoint_hash' => hash('sha256', $data['endpoint'])],
            [
                'user_id' => $user->id,
                'endpoint' => $data['endpoint'],
                'public_key' => $data['keys']['p256dh'],
                'auth_token' => $data['keys']['auth'],
                'user_agent' => $userAgent ? mb_substr($userAgent, 0, 255) : null,
            ],
        );
    }

    public function unsubscribe(User $user, string $endpoint): void
    {
        $user->pushSubscriptions()->where('endpoint_hash', hash('sha256', $endpoint))->delete();
    }

    /**
     * Send to every browser of a user who wants this kind of message
     * (order_ready, rewards, promos). Returns how many were delivered.
     *
     * @param  array{title: string, body?: string, url?: string, tag?: string}  $message
     */
    public function send(User $user, string $kind, array $message): int
    {
        if (! $this->enabled() || ! $user->wantsPush($kind)) {
            return 0;
        }

        $payload = json_encode($message + ['kind' => $kind], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $sent = 0;

        foreach ($user->pushSubscriptions as $subscription) {
            $sent += $this->deliver($subscription, $payload) ? 1 : 0;
        }

        return $sent;
    }

    private function deliver(PushSubscription $subscription, string $payload): bool
    {
        try {
            $parts = parse_url($subscription->endpoint);
            $audience = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

            $response = Http::timeout(10)
                ->withHeaders([
                    'Authorization' => WebPushCrypto::vapidHeader(
                        $audience,
                        config('webpush.subject'),
                        config('webpush.public_key'),
                        config('webpush.private_key'),
                        now()->addHours(12)->timestamp,
                    ),
                    'TTL' => (string) config('webpush.ttl'),
                    'Content-Encoding' => 'aes128gcm',
                    'Urgency' => 'high',
                ])
                ->withBody(WebPushCrypto::encrypt($payload, $subscription->public_key, $subscription->auth_token), 'application/octet-stream')
                ->post($subscription->endpoint);
        } catch (Throwable $e) {
            Log::warning('Web push failed', ['subscription' => $subscription->id, 'error' => $e->getMessage()]);

            return false;
        }

        // Gone or unknown: the browser dropped this subscription.
        if (in_array($response->status(), [404, 410], true)) {
            $subscription->delete();

            return false;
        }

        if (! $response->successful()) {
            Log::warning('Web push refused', ['subscription' => $subscription->id, 'status' => $response->status()]);
        }

        return $response->successful();
    }
}
