<?php

namespace App\Jobs;

use App\Models\WebhookDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * POSTs one signed event to the partner. Retries with backoff for non-2xx responses and network errors.
 * Header: X-BQR-Signature: t=<unix time>,v1=<hex HMAC-SHA256 of "<t>.<raw body>" with the client's webhook secret>
 */
class SendPartnerWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public function __construct(public int $deliveryId)
    {
    }

    /** @return list<int> seconds between attempts */
    public function backoff(): array
    {
        return [30, 120, 600, 3600];
    }

    public function handle(): void
    {
        $delivery = WebhookDelivery::with('apiClient')->find($this->deliveryId);

        if (! $delivery || $delivery->status === 'delivered') {
            return;
        }

        $client = $delivery->apiClient;

        if (! $client || ! $client->is_active || blank($client->webhook_url)) {
            $delivery->update(['status' => 'failed', 'last_error' => 'Webhook is disabled or not configured.']);

            return;
        }

        if ($this->unsafeHost($client->webhook_url)) {
            $delivery->update(['status' => 'failed', 'last_error' => 'Webhook URL does not resolve to a public address.']);

            return;
        }

        $body = json_encode($delivery->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, (string) $client->webhook_secret);

        $delivery->increment('attempts');

        try {
            $response = Http::timeout(10)
                ->withHeaders([
                    'User-Agent' => 'BanglaQR-Webhook/1.0',
                    'X-BQR-Event' => $delivery->event,
                    'X-BQR-Delivery' => (string) $delivery->id,
                    'X-BQR-Signature' => "t={$timestamp},v1={$signature}",
                ])
                ->withBody($body, 'application/json')
                ->post($client->webhook_url);
        } catch (Throwable $e) {
            $delivery->update(['last_error' => Str::limit($e->getMessage(), 250)]);
            throw $e;
        }

        $delivery->update(['response_code' => $response->status()]);

        if ($response->successful()) {
            $delivery->update(['status' => 'delivered', 'delivered_at' => now(), 'last_error' => null]);

            return;
        }

        $delivery->update(['last_error' => 'HTTP '.$response->status()]);

        throw new RuntimeException("Webhook endpoint answered HTTP {$response->status()}.");
    }

    public function failed(Throwable $e): void
    {
        WebhookDelivery::whereKey($this->deliveryId)->update(['status' => 'failed', 'last_error' => Str::limit($e->getMessage(), 250)]);
    }

    /** Refuse private and reserved addresses so a webhook URL can't be pointed at internal services. */
    private function unsafeHost(string $url): bool
    {
        if (app()->environment('local', 'testing')) {
            return false;
        }

        $host = parse_url($url, PHP_URL_HOST);
        if (! $host) {
            return true;
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if ($ips === []) {
            return true;
        }

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return true;
            }
        }

        return false;
    }
}
