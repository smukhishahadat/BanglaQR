<?php

namespace Tests\Feature;

use App\Models\Merchant;
use App\Models\Settlement;
use App\Models\Transaction;
use App\Services\BanglaQrGenerator;
use App\Services\SettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesMerchants;
use Tests\TestCase;

class PspCallbackTest extends TestCase
{
    use MakesMerchants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['bangla_qr.psp_secret' => 'test-secret']);
    }

    private function callback(array $payload, ?string $secret = 'test-secret')
    {
        $body = json_encode($payload);

        return $this->call('POST', '/api/v1/psp/callback', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SIGNATURE' => hash_hmac('sha256', $body, $secret ?? 'x'),
        ], $body);
    }

    private function payload(Merchant $m, array $over = []): array
    {
        return $over + [
            'txn_ref' => 'PSP-'.uniqid(), 'merchant_code' => $m->merchant_code, 'amount' => 1000,
            'channel' => 'bkash', 'status' => 'success', 'payer_account' => '01712345678',
        ];
    }

    public function test_rejects_bad_signatures(): void
    {
        $m = $this->makeMerchant();

        $this->callback($this->payload($m), 'wrong')->assertStatus(401);
        $this->assertSame(0, Transaction::count());
    }

    public function test_records_payment_with_mdr_and_is_idempotent(): void
    {
        $m = $this->makeMerchant(Merchant::APPROVED, 2.0);
        $p = $this->payload($m);

        $this->callback($p)->assertStatus(201)->assertJson(['mdr' => '20.00', 'net' => '980.00']);
        $this->callback($p)->assertStatus(200);

        $this->assertSame(1, Transaction::count());
    }

    public function test_inactive_merchants_are_refused(): void
    {
        $m = $this->makeMerchant(Merchant::SUSPENDED);

        $this->callback($this->payload($m))->assertStatus(422);
        $this->assertSame(0, Transaction::count());
    }

    public function test_dynamic_qr_must_match_amount_and_is_single_use(): void
    {
        $m = $this->makeMerchant();
        $qr = $m->qrCodes()->create([
            'type' => 'dynamic', 'label' => 'Bill', 'reference' => 'INVTEST0001', 'amount' => 500,
            'status' => 'active', 'payload' => (new BanglaQrGenerator())->build($m, 500.0, 'INVTEST0001'),
        ]);

        $this->callback($this->payload($m, ['amount' => 499, 'qr_reference' => 'INVTEST0001']))->assertStatus(422);
        $this->callback($this->payload($m, ['amount' => 500, 'qr_reference' => 'INVTEST0001']))->assertStatus(201);
        $this->callback($this->payload($m, ['amount' => 500, 'qr_reference' => 'INVTEST0001']))->assertStatus(422);

        $this->assertSame('used', $qr->fresh()->status);
    }

    public function test_failed_payments_carry_no_mdr_and_are_not_settled(): void
    {
        $m = $this->makeMerchant();

        $this->callback($this->payload($m, ['status' => 'failed']))->assertStatus(201)->assertJson(['mdr' => '0.00']);
        $this->callback($this->payload($m, ['amount' => 200]))->assertStatus(201);

        $s = app(SettlementService::class)->generate($m, now()->endOfDay());

        $this->assertSame(1, $s->txn_count);
        $this->assertSame('200.00', (string) $s->gross_amount);
        $this->assertSame(Settlement::PENDING, $s->status);
        $this->assertNull(app(SettlementService::class)->generate($m, now()->endOfDay()), 'nothing left to settle');
    }
}
