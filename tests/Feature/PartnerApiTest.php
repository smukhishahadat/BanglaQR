<?php

namespace Tests\Feature;

use App\Jobs\SendPartnerWebhook;
use App\Models\ApiClient;
use App\Models\Merchant;
use App\Models\QrCode;
use App\Models\User;
use App\Services\BanglaQrGenerator;
use App\Services\PartnerWebhooks;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\Concerns\MakesMerchants;
use Tests\TestCase;

class PartnerApiTest extends TestCase
{
    use MakesMerchants, RefreshDatabase;

    /** @return array{0:ApiClient,1:string} client and its plain key */
    private function client(?array $scopes = null, array $over = []): array
    {
        [$plain, $prefix, $hash] = ApiClient::issueKey();

        $client = ApiClient::create($over + [
            'name' => 'Demo Partner', 'key_prefix' => $prefix, 'key_hash' => $hash,
            'scopes' => $scopes ?? array_keys(ApiClient::SCOPES), 'rate_limit' => 60,
        ]);

        return [$client, $plain];
    }

    /** A client linked to one approved merchant. */
    private function linked(?array $scopes = null, array $over = []): array
    {
        [$client, $key] = $this->client($scopes, $over);
        $merchant = $this->makeMerchant();
        $client->merchants()->attach($merchant->id);

        return [$client, $key, $merchant];
    }

    private function api(string $key, string $method, string $path, array $data = [])
    {
        return $this->withToken($key)->json($method, "/api/partner/v1{$path}", $data);
    }

    private function dynamicBody(Merchant $m, array $over = []): array
    {
        return $over + ['merchant_code' => $m->merchant_code, 'type' => 'dynamic', 'amount' => 250, 'label' => 'Order 1', 'external_ref' => 'order-1'];
    }

    public function test_requests_without_a_valid_key_are_rejected(): void
    {
        [$client, $key] = $this->client();

        $this->getJson('/api/partner/v1/merchants')->assertStatus(401)->assertJsonPath('error.code', 'unauthenticated');
        $this->api('bqr_live_wrong', 'GET', '/merchants')->assertStatus(401)->assertJsonPath('error.code', 'invalid_api_key');

        $client->update(['is_active' => false]);
        $this->api($key, 'GET', '/merchants')->assertStatus(401)->assertJsonPath('error.code', 'invalid_api_key');

        $this->assertDatabaseMissing('api_clients', ['key_hash' => $key]);
        $this->assertSame(hash('sha256', $key), $client->fresh()->key_hash, 'only the hash is stored');
    }

    public function test_scopes_are_enforced(): void
    {
        [, $key, $m] = $this->linked(['qr:read']);

        $this->api($key, 'POST', '/qr', $this->dynamicBody($m))->assertStatus(403)->assertJsonPath('error.code', 'insufficient_scope');
        $this->api($key, 'GET', '/merchants')->assertStatus(403)->assertJsonPath('error.code', 'insufficient_scope');
        $this->api($key, 'GET', '/qr')->assertOk();
    }

    public function test_ip_allow_list_is_enforced(): void
    {
        [$client, $key] = $this->client();

        $client->update(['allowed_ips' => ['203.0.113.7']]);
        $this->api($key, 'GET', '/merchants')->assertStatus(403)->assertJsonPath('error.code', 'ip_not_allowed');

        $client->update(['allowed_ips' => ['198.51.100.0/24', '127.0.0.0/8']]);
        $this->api($key, 'GET', '/merchants')->assertOk();
    }

    public function test_requests_are_rate_limited_per_client(): void
    {
        [, $key] = $this->client(null, ['rate_limit' => 2]);

        $this->api($key, 'GET', '/merchants')->assertOk()->assertHeader('X-RateLimit-Limit', '2');
        $this->api($key, 'GET', '/merchants')->assertOk();
        $this->api($key, 'GET', '/merchants')->assertStatus(429)->assertJsonPath('error.code', 'rate_limited')->assertHeader('Retry-After');
    }

    public function test_creates_a_dynamic_qr_with_a_valid_bangla_qr_payload(): void
    {
        [$client, $key, $m] = $this->linked();

        $res = $this->api($key, 'POST', '/qr', $this->dynamicBody($m))->assertCreated();

        $d = $res->json('data');
        $gen = new BanglaQrGenerator();
        $this->assertSame(26, strlen($d['id']));
        $this->assertSame('dynamic', $d['type']);
        $this->assertSame('250.00', $d['amount']);
        $this->assertSame('active', $d['status']);
        $this->assertStringStartsWith('INV', $d['reference']);
        $this->assertTrue($gen->isValid($d['payload']));
        $this->assertSame('12', $gen->parse($d['payload'])['01']);
        $this->assertSame('250.00', $gen->parse($d['payload'])['54']);
        $this->assertSame($m->merchant_code, $gen->parse($d['payload'])[26]['01']);
        $this->assertEqualsWithDelta(30, now()->diffInMinutes($d['expires_at'], false), 1, 'default expiry is 30 minutes');
        $this->assertStringContainsString("/api/partner/v1/qr/{$d['id']}/image", $d['image_url']);
        $this->assertSame($client->id, QrCode::firstOrFail()->api_client_id);
    }

    public function test_creates_a_static_qr_and_refuses_an_amount_for_it(): void
    {
        [, $key, $m] = $this->linked();
        $body = ['merchant_code' => $m->merchant_code, 'type' => 'static', 'label' => 'Counter'];

        $d = $this->api($key, 'POST', '/qr', $body)->assertCreated()->json('data');
        $this->assertNull($d['amount']);
        $this->assertNull($d['expires_at']);
        $this->assertSame('11', (new BanglaQrGenerator())->parse($d['payload'])['01']);

        $this->api($key, 'POST', '/qr', $body + ['amount' => 100])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['amount']]]);
    }

    public function test_include_svg_returns_the_image_inline(): void
    {
        [, $key, $m] = $this->linked();

        $this->api($key, 'POST', '/qr?include=svg', $this->dynamicBody($m))->assertCreated()->assertJsonPath('data.image_svg', fn ($svg) => str_contains($svg, '<svg'));
    }

    public function test_validation_errors_use_the_documented_shape(): void
    {
        [, $key] = $this->linked();

        $this->api($key, 'POST', '/qr', [])->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonStructure(['error' => ['code', 'message', 'details' => ['merchant_code', 'type', 'label']]]);
    }

    public function test_cannot_create_for_unlinked_unknown_or_inactive_merchants(): void
    {
        [$client, $key, $m] = $this->linked();
        $stranger = $this->makeMerchant();
        $pending = $this->makeMerchant(Merchant::PENDING);
        $client->merchants()->attach($pending->id);

        $this->api($key, 'POST', '/qr', $this->dynamicBody($stranger))->assertStatus(403)->assertJsonPath('error.code', 'merchant_not_linked');
        $this->api($key, 'POST', '/qr', $this->dynamicBody($m, ['merchant_code' => 'BQ00000000']))->assertStatus(403)->assertJsonPath('error.code', 'merchant_not_linked');
        $this->api($key, 'POST', '/qr', $this->dynamicBody($pending))->assertStatus(409)->assertJsonPath('error.code', 'merchant_not_active');
        $this->assertSame(0, QrCode::count());
    }

    public function test_external_ref_makes_creation_idempotent(): void
    {
        [, $key, $m] = $this->linked();

        $first = $this->api($key, 'POST', '/qr', $this->dynamicBody($m))->assertCreated()->json('data.id');
        $this->api($key, 'POST', '/qr', $this->dynamicBody($m))->assertOk()->assertHeader('Idempotent-Replay', 'true')->assertJsonPath('data.id', $first);
        $this->assertSame(1, QrCode::count());

        $this->api($key, 'POST', '/qr', $this->dynamicBody($m, ['amount' => 999]))->assertStatus(409)->assertJsonPath('error.code', 'external_ref_conflict');

        // The same reference under a different client is independent.
        [$other, $otherKey] = $this->client();
        $other->merchants()->attach($m->id);
        $this->api($otherKey, 'POST', '/qr', $this->dynamicBody($m))->assertCreated();
        $this->assertSame(2, QrCode::count());
    }

    public function test_a_client_only_sees_its_own_qr_codes(): void
    {
        [$a, $keyA, $m] = $this->linked();
        [$b, $keyB] = $this->client();
        $b->merchants()->attach($m->id);

        $id = $this->api($keyA, 'POST', '/qr', $this->dynamicBody($m))->json('data.id');
        $m->qrCodes()->create(['type' => 'static', 'label' => 'Portal QR', 'status' => 'active', 'payload' => (new BanglaQrGenerator())->build($m)]);

        $this->api($keyB, 'GET', "/qr/{$id}")->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->api($keyB, 'GET', "/qr/{$id}/image")->assertNotFound();
        $this->api($keyB, 'POST', "/qr/{$id}/disable")->assertNotFound();
        $this->assertSame(0, $this->api($keyB, 'GET', '/qr')->json('meta.total'));

        $list = $this->api($keyA, 'GET', '/qr?external_ref=order-1&status=active&type=dynamic')->assertOk();
        $this->assertSame(1, $list->json('meta.total'));
        $this->assertSame($id, $list->json('data.0.id'));
        $this->assertSame(1, $this->api($keyA, 'GET', '/qr')->json('meta.total'), "the merchant's own portal QR is not exposed");
    }

    public function test_image_endpoint_returns_svg(): void
    {
        [, $key, $m] = $this->linked();
        $id = $this->api($key, 'POST', '/qr', $this->dynamicBody($m))->json('data.id');

        $res = $this->withToken($key)->get("/api/partner/v1/qr/{$id}/image?size=256")->assertOk();

        $this->assertStringContainsString('image/svg+xml', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('<svg', $res->getContent());
    }

    public function test_disable_works_until_the_qr_has_been_paid(): void
    {
        Queue::fake();
        [, $key, $m] = $this->linked();
        $a = $this->api($key, 'POST', '/qr', $this->dynamicBody($m, ['external_ref' => 'a']))->json('data');
        $b = $this->api($key, 'POST', '/qr', $this->dynamicBody($m, ['external_ref' => 'b']))->json('data');

        $this->api($key, 'POST', "/qr/{$a['id']}/disable")->assertOk()->assertJsonPath('data.status', 'disabled');

        app(PaymentService::class)->record($m, ['psp_ref' => 'PSP-B', 'amount' => 250, 'channel' => 'bkash', 'qr_reference' => $b['reference']]);
        $this->api($key, 'POST', "/qr/{$b['id']}/disable")->assertStatus(409)->assertJsonPath('error.code', 'qr_already_used');
    }

    public function test_payments_on_a_client_qr_show_up_in_the_api_and_trigger_a_webhook(): void
    {
        Queue::fake();
        [$client, $key, $m] = $this->linked(null, ['webhook_url' => 'https://partner.example.test/hook', 'webhook_secret' => 'whsec_test']);
        $qr = $this->api($key, 'POST', '/qr', $this->dynamicBody($m))->json('data');

        // A payment on a QR that is not the client's creates no webhook and no API visibility.
        $own = $m->qrCodes()->create(['type' => 'dynamic', 'label' => 'x', 'reference' => 'INVOWN00001', 'amount' => 100, 'status' => 'active', 'payload' => 'x']);
        app(PaymentService::class)->record($m, ['psp_ref' => 'PSP-OWN', 'amount' => 100, 'channel' => 'nagad', 'qr_reference' => 'INVOWN00001']);
        Queue::assertNothingPushed();

        app(PaymentService::class)->record($m, ['psp_ref' => 'PSP-1', 'amount' => 250, 'channel' => 'bkash', 'qr_reference' => $qr['reference']]);

        Queue::assertPushed(SendPartnerWebhook::class, 1);
        $delivery = $client->deliveries()->firstOrFail();
        $this->assertSame('payment.succeeded', $delivery->event);
        $this->assertSame('order-1', $delivery->payload['data']['external_ref']);
        $this->assertSame('PSP-1', $delivery->payload['data']['txn_ref']);
        $this->assertSame('250.00', $delivery->payload['data']['amount']);

        $show = $this->api($key, 'GET', "/qr/{$qr['id']}")->assertOk();
        $show->assertJsonPath('data.status', 'used')->assertJsonPath('data.payment.txn_ref', 'PSP-1');

        $txns = $this->api($key, 'GET', '/transactions')->assertOk();
        $this->assertSame(1, $txns->json('meta.total'));
        $this->assertSame('order-1', $txns->json('data.0.external_ref'));
        $txns->assertJsonMissingPath('data.0.mdr_amount')->assertJsonMissingPath('data.0.net_amount');
        $this->assertSame(0, $this->api($key, 'GET', '/transactions?status=failed')->json('meta.total'));
    }

    public function test_no_webhook_is_queued_when_the_client_has_no_webhook_url(): void
    {
        Queue::fake();
        [, $key, $m] = $this->linked();
        $qr = $this->api($key, 'POST', '/qr', $this->dynamicBody($m))->json('data');

        app(PaymentService::class)->record($m, ['psp_ref' => 'PSP-2', 'amount' => 250, 'channel' => 'bkash', 'qr_reference' => $qr['reference']]);

        Queue::assertNothingPushed();
    }

    public function test_webhook_is_signed_and_marked_delivered(): void
    {
        Queue::fake();
        Http::fake(['partner.example.test/*' => Http::response('ok', 200)]);
        [$client, $key, $m] = $this->linked(null, ['webhook_url' => 'https://partner.example.test/hook', 'webhook_secret' => 'whsec_test']);
        $qr = $this->api($key, 'POST', '/qr', $this->dynamicBody($m))->json('data');
        app(PaymentService::class)->record($m, ['psp_ref' => 'PSP-3', 'amount' => 250, 'channel' => 'bkash', 'qr_reference' => $qr['reference']]);

        $delivery = $client->deliveries()->firstOrFail();
        (new SendPartnerWebhook($delivery->id))->handle();

        Http::assertSent(function ($request) {
            parse_str(str_replace(',', '&', $request->header('X-BQR-Signature')[0]), $sig);

            return $request->url() === 'https://partner.example.test/hook'
                && $request->header('X-BQR-Event')[0] === 'payment.succeeded'
                && hash_equals(hash_hmac('sha256', $sig['t'].'.'.$request->body(), 'whsec_test'), $sig['v1'])
                && json_decode($request->body(), true)['data']['txn_ref'] === 'PSP-3';
        });

        $delivery->refresh();
        $this->assertSame('delivered', $delivery->status);
        $this->assertSame(1, $delivery->attempts);
        $this->assertSame(200, $delivery->response_code);
    }

    public function test_failed_webhooks_are_retried_then_marked_failed(): void
    {
        Http::fake(['partner.example.test/*' => Http::response('nope', 500)]);
        [$client] = $this->linked(null, ['webhook_url' => 'https://partner.example.test/hook', 'webhook_secret' => 'whsec_test']);
        $delivery = $client->deliveries()->create(['event' => 'payment.succeeded', 'payload' => ['id' => 'evt_1', 'data' => []]]);

        try {
            (new SendPartnerWebhook($delivery->id))->handle();
            $this->fail('A non-2xx answer should make the job retry.');
        } catch (RuntimeException) {
            // expected: the queue will retry
        }

        $delivery->refresh();
        $this->assertSame('pending', $delivery->status);
        $this->assertSame('HTTP 500', $delivery->last_error);

        (new SendPartnerWebhook($delivery->id))->failed(new RuntimeException('gave up'));
        $this->assertSame('failed', $delivery->fresh()->status);
    }

    public function test_merchants_endpoint_lists_only_linked_merchants(): void
    {
        [$client, $key, $m] = $this->linked();
        $pending = $this->makeMerchant(Merchant::PENDING);
        $client->merchants()->attach($pending->id);
        $this->makeMerchant();   // not linked

        $res = $this->api($key, 'GET', '/merchants')->assertOk();

        $this->assertCount(2, $res->json('data'));
        $this->assertEqualsCanonicalizing([true, false], array_column($res->json('data'), 'can_issue_qr'));
    }

    public function test_admin_manages_clients_and_the_key_is_shown_once(): void
    {
        $admin = $this->makeUser(User::ADMIN);
        $m = $this->makeMerchant();

        $this->actingAs($admin)->post('/admin/api-clients', ['name' => 'Bad IP', 'scopes' => ['qr:create'], 'rate_limit' => 60, 'allowed_ips' => 'not-an-ip'])
            ->assertSessionHasErrors('allowed_ips');

        $this->actingAs($admin)->post('/admin/api-clients', [
            'name' => 'Acme Pay', 'scopes' => ['qr:create', 'qr:read', 'merchants:read'], 'rate_limit' => 100,
            'allowed_ips' => "127.0.0.1\n10.0.0.0/8", 'webhook_url' => 'https://acme.example.test/hook', 'merchant_ids' => [$m->id],
        ])->assertSessionHasNoErrors();

        $client = ApiClient::firstOrFail();
        $key = session('new_key');
        $this->assertStringStartsWith('bqr_live_', $key);
        $this->assertSame(hash('sha256', $key), $client->key_hash);
        $this->assertSame(['127.0.0.1', '10.0.0.0/8'], $client->allowed_ips);
        $this->assertStringStartsWith('whsec_', $client->webhook_secret);
        $this->assertSame([$m->id], $client->merchants()->pluck('merchants.id')->all());

        // The key appears once, on the page the admin lands on, and never again.
        $this->actingAs($admin)->get("/admin/api-clients/{$client->id}")->assertOk()->assertSee('Acme Pay')->assertSee($key);
        $this->actingAs($admin)->get("/admin/api-clients/{$client->id}")->assertOk()->assertDontSee($key);
        $this->api($key, 'GET', '/merchants')->assertOk();

        // Rotation kills the old key at once.
        $this->actingAs($admin)->post("/admin/api-clients/{$client->id}/rotate");
        $new = session('new_key');
        $this->assertNotSame($key, $new);
        $this->api($key, 'GET', '/merchants')->assertStatus(401);
        $this->api($new, 'GET', '/merchants')->assertOk();

        // So does revocation.
        $this->actingAs($admin)->patch("/admin/api-clients/{$client->id}/toggle");
        $this->api($new, 'GET', '/merchants')->assertStatus(401);
    }

    public function test_only_admins_manage_api_clients(): void
    {
        foreach ([User::STAFF, User::MANAGER, User::OFFICER, User::ACCOUNTS, User::CUSTOMER] as $role) {
            $this->actingAs($this->makeUser($role))->get('/admin/api-clients')->assertForbidden();
        }
        $this->actingAs($this->makeUser(User::ADMIN))->get('/admin/api-clients')->assertOk();
    }

    public function test_merchants_can_see_which_qr_codes_were_created_through_the_api(): void
    {
        [, $key, $m] = $this->linked();
        $this->api($key, 'POST', '/qr', $this->dynamicBody($m))->assertCreated();

        $this->actingAs($m->user)->get('/customer/qr')->assertOk()->assertSee('Demo Partner');
    }
}
