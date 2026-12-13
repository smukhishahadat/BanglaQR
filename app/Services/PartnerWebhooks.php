<?php

namespace App\Services;

use App\Jobs\SendPartnerWebhook;
use App\Models\Transaction;
use App\Models\WebhookDelivery;
use Illuminate\Support\Str;

/** Queues a signed webhook to the API client that created the QR code a payment was made on. */
class PartnerWebhooks
{
    public function paymentEvent(Transaction $txn): ?WebhookDelivery
    {
        $qr = $txn->qrCode;
        $client = $qr?->apiClient;

        if (! $client || ! $client->is_active || blank($client->webhook_url)) {
            return null;
        }

        $event = $txn->status === Transaction::SUCCESS ? 'payment.succeeded' : 'payment.failed';

        $delivery = $client->deliveries()->create([
            'event' => $event,
            'payload' => [
                'id' => 'evt_'.strtolower((string) Str::ulid()),
                'type' => $event,
                'created_at' => now()->toIso8601String(),
                'data' => [
                    'qr_id' => $qr->public_id,
                    'external_ref' => $qr->external_ref,
                    'merchant_code' => $txn->merchant->merchant_code,
                    'txn_ref' => $txn->psp_ref,
                    'amount' => number_format((float) $txn->amount, 2, '.', ''),
                    'currency' => $txn->currency,
                    'channel' => $txn->channel,
                    'status' => $txn->status,
                    'paid_at' => $txn->paid_at?->toIso8601String(),
                ],
            ],
        ]);

        SendPartnerWebhook::dispatch($delivery->id);

        return $delivery;
    }
}
