<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\QrCode;
use App\Models\Settlement;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Services\PaymentService;
use App\Services\QrIssuer;
use App\Services\SettlementService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesMerchants;
use Tests\TestCase;

class AdminPortalTest extends TestCase
{
    use MakesMerchants, RefreshDatabase;

    private function pay(Merchant $m, float $amount, $when = null, string $status = 'success', string $channel = 'bkash', ?string $ref = null)
    {
        return app(PaymentService::class)->record($m, [
            'psp_ref' => $ref ?? 'T'.uniqid(), 'amount' => $amount, 'channel' => $channel, 'status' => $status, 'paid_at' => $when ?? now()->subDay(),
        ]);
    }

    public function test_money_formatting_matches_the_design(): void
    {
        $this->assertSame('৳48.2M', Money::compact(48_200_000));
        $this->assertSame('৳6.4M', Money::compact(6_400_000));
        $this->assertSame('৳482.3K', Money::compact(482_300));
        $this->assertSame('৳1,250', Money::compact(1250));
        $this->assertSame(12.4, Money::change(1124, 1000));
        $this->assertNull(Money::change(100, 0));
        $this->assertSame(['+12.4% vs last week', 'up'], Money::delta(12.4, '%', 'vs last week'));
        $this->assertSame(['−0.3 pts vs last week', 'down'], Money::delta(-0.3, ' pts', 'vs last week'));
        $this->assertSame(['No earlier data', 'flat'], Money::delta(null, '%', 'vs last week'));
    }

    public function test_shell_has_grouped_navigation_topbar_and_user_menu(): void
    {
        $admin = $this->makeUser(User::ADMIN);

        $this->actingAs($admin)->get('/admin')->assertOk()
            ->assertSee('BanglaQR')
            ->assertSee('Payments')->assertSee('Merchants')->assertSee('System')
            ->assertSee('QR codes')->assertSee('Users &amp; roles', false)->assertSee('Audit log')->assertSee('Reports')
            ->assertSee('Search merchants, QR ID, transaction', false)
            ->assertSee('System online')
            ->assertSee('<span class="avatar">AT</span>', false)
            ->assertSee('Sign out');
    }

    public function test_navigation_only_offers_what_the_role_can_use(): void
    {
        $this->actingAs($this->makeUser(User::STAFF))->get('/staff')->assertOk()
            ->assertSee('Onboard merchant')->assertDontSee('Audit log')->assertDontSee('API clients');

        $this->actingAs($this->makeMerchant()->user)->get('/merchant')->assertOk()
            ->assertDontSee('Search merchants')->assertDontSee('System online')->assertSee('Profile &amp; KYC', false);

        $this->actingAs($this->makeUser(User::MANAGER))->get('/manager')->assertOk()->assertDontSee('Search merchants');
    }

    public function test_dashboard_kpis_compare_against_the_previous_period(): void
    {
        $m = $this->makeMerchant();
        $m->update(['reviewed_at' => now()]);
        $this->makeMerchant(Merchant::PENDING);

        $this->pay($m, 1000, now()->subDays(10));                 // previous period
        $this->pay($m, 1500);                                     // this period
        $this->pay($m, 1500);
        $this->pay($m, 500, now()->subDay(), 'failed');

        $this->actingAs($this->makeUser(User::ADMIN))->get('/admin')->assertOk()
            ->assertSee('Total volume')->assertSee('৳3,000')
            ->assertSee('+200.0% vs last week')
            ->assertSee('66.7%')->assertSee('−33.3 pts vs last week')
            ->assertSee('+1 new')
            ->assertSee('Daily payment volume')->assertSee('Recent transactions')->assertSee('Alerts')
            ->assertSee('1 merchant awaiting KYC review');
    }

    public function test_dashboard_period_can_be_changed_and_ignores_unknown_values(): void
    {
        $admin = $this->makeUser(User::ADMIN);

        $this->actingAs($admin)->get('/admin?days=30')->assertOk()->assertSee('last 30 days');
        $this->actingAs($admin)->get('/admin?days=9999')->assertOk()->assertSee('last 7 days');
    }

    public function test_dashboard_previews_a_static_qr_with_download_and_print(): void
    {
        $m = $this->makeMerchant();
        $qr = app(QrIssuer::class)->issue($m, 'static', 'Counter');

        $this->actingAs($this->makeUser(User::ADMIN))->get('/admin')->assertOk()
            ->assertSee('Merchant QR preview')->assertSee($qr->displayId())->assertSee('Static QR')->assertSee('<svg', false)
            ->assertSee("/admin/qr/{$qr->id}/download", false)->assertSee("/admin/qr/{$qr->id}?print=1", false)
            ->assertSee('Generate QR');
    }

    public function test_dashboard_alerts_flag_failure_spikes(): void
    {
        $m = $this->makeMerchant();
        foreach (range(1, 6) as $i) {
            $this->pay($m, 100, now()->subHour(), 'failed');
        }

        $this->actingAs($this->makeUser(User::ADMIN))->get('/admin')->assertSee('Failed payment spike at 1 merchant');
    }

    public function test_qr_codes_can_be_browsed_filtered_and_searched_by_display_id(): void
    {
        $m = $this->makeMerchant();
        $a = app(QrIssuer::class)->issue($m, 'static', 'Alpha counter');
        $b = app(QrIssuer::class)->issue($m, 'dynamic', 'Beta bill', 100.0, 30);
        $client = ApiClient::create(['name' => 'Acme Pay', 'key_prefix' => 'x', 'key_hash' => hash('sha256', 'k'), 'scopes' => ['qr:create']]);
        $c = app(QrIssuer::class)->issue($m, 'static', 'Gamma via api', null, null, $client);
        $admin = $this->makeUser(User::ADMIN);

        $this->actingAs($admin)->get('/admin/qr')->assertOk()->assertSee('Alpha counter')->assertSee('Beta bill')->assertSee('API · Acme Pay');
        $this->actingAs($admin)->get('/admin/qr?q='.$b->displayId())->assertSee('Beta bill')->assertDontSee('Alpha counter');
        $this->actingAs($admin)->get('/admin/qr?source=api')->assertSee('Gamma via api')->assertDontSee('Alpha counter');
        $this->actingAs($admin)->get('/admin/qr?type=dynamic')->assertSee('Beta bill')->assertDontSee('Gamma via api');
    }

    public function test_qr_detail_download_and_print(): void
    {
        $qr = app(QrIssuer::class)->issue($this->makeMerchant(), 'dynamic', 'Table 4', 250.0, 30);
        $admin = $this->makeUser(User::ADMIN);

        $this->actingAs($admin)->get("/admin/qr/{$qr->id}")->assertOk()
            ->assertSee($qr->displayId())->assertSee($qr->payload)->assertSee('<svg', false)->assertSee('Download SVG')
            ->assertDontSee('addEventListener', false);
        $this->actingAs($admin)->get("/admin/qr/{$qr->id}?print=1")->assertSee("addEventListener('load'", false);

        $res = $this->actingAs($admin)->get("/admin/qr/{$qr->id}/download")->assertOk();
        $this->assertStringContainsString('image/svg+xml', $res->headers->get('Content-Type'));
        $this->assertStringContainsString($qr->displayId(), $res->headers->get('Content-Disposition'));
    }

    public function test_admin_and_staff_generate_qr_codes_for_approved_merchants_only(): void
    {
        $m = $this->makeMerchant();
        $pending = $this->makeMerchant(Merchant::PENDING);

        foreach (['/admin' => User::ADMIN, '/staff' => User::STAFF] as $prefix => $role) {
            $this->actingAs($this->makeUser($role))->get("{$prefix}/qr/create")->assertOk();
            $this->actingAs($this->makeUser($role))->post("{$prefix}/qr", ['merchant_id' => $m->id, 'type' => 'dynamic', 'label' => 'Bill', 'amount' => 500, 'expires_in' => 15])
                ->assertSessionHasNoErrors()->assertRedirect();
        }
        $this->assertSame(2, QrCode::count());
        $this->assertTrue(AuditLog::where('action', 'qr.issued')->exists());

        $this->actingAs($this->makeUser(User::ADMIN))->post('/admin/qr', ['merchant_id' => $pending->id, 'type' => 'static', 'label' => 'x'])->assertSessionHasErrors('merchant_id');
        $this->actingAs($this->makeUser(User::ADMIN))->post('/admin/qr', ['merchant_id' => $m->id, 'type' => 'dynamic', 'label' => 'x'])->assertSessionHasErrors('amount');
        $this->assertSame(2, QrCode::count());

        $this->actingAs($this->makeUser(User::OFFICER))->get('/officer/qr/create')->assertNotFound();
    }

    public function test_only_admin_and_officer_can_disable_a_qr(): void
    {
        $qr = app(QrIssuer::class)->issue($this->makeMerchant(), 'static', 'Counter');

        $this->actingAs($this->makeUser(User::STAFF))->patch("/staff/qr/{$qr->id}/disable")->assertForbidden();
        $this->actingAs($this->makeUser(User::ACCOUNTS))->patch("/accounts/qr/{$qr->id}/disable")->assertForbidden();
        $this->assertSame('active', $qr->fresh()->status);

        $this->actingAs($this->makeUser(User::OFFICER))->patch("/officer/qr/{$qr->id}/disable")->assertSessionHasNoErrors();
        $this->assertSame('disabled', $qr->fresh()->status);
        $this->assertTrue(AuditLog::where('action', 'qr.disabled')->exists());
    }

    public function test_top_bar_search_finds_merchants_qr_codes_and_transactions(): void
    {
        $m = $this->makeMerchant();
        $qr = app(QrIssuer::class)->issue($m, 'static', 'Counter');
        $this->pay($m, 250, null, 'success', 'bkash', 'PSP-FINDME-1');
        $this->makeMerchant()->update(['business_name' => 'Unrelated Shop']);
        $admin = $this->makeUser(User::ADMIN);

        $this->actingAs($admin)->get('/admin/search?q='.urlencode('Test Mart'))->assertOk()->assertSee('Test Mart')->assertDontSee('Unrelated Shop');
        $this->actingAs($admin)->get('/admin/search?q='.$qr->displayId())->assertSee($qr->displayId());
        $this->actingAs($admin)->get('/admin/search?q=FINDME')->assertSee('PSP-FINDME-1')->assertSee('250.00');
        $this->actingAs($admin)->get('/admin/search?q=a')->assertSee('at least two characters');

        $this->actingAs($this->makeUser(User::STAFF))->get('/staff/search?q='.urlencode('Test Mart'))->assertOk()->assertSee('Test Mart');
        $this->actingAs($this->makeMerchant()->user)->get('/merchant/search?q=x')->assertNotFound();
    }

    public function test_reports_summarise_a_period_and_export_by_merchant(): void
    {
        $m = $this->makeMerchant();   // 2% MDR
        $this->pay($m, 1000, now()->subDays(2), 'success', 'bkash');
        $this->pay($m, 3000, now()->subDays(2), 'success', 'card');
        $this->pay($m, 500, now()->subDays(2), 'failed', 'card');
        $admin = $this->makeUser(User::ADMIN);

        $this->actingAs($admin)->get('/admin/reports')->assertOk()
            ->assertSee('Successful volume')->assertSee('৳4,000')->assertSee('66.7%')
            ->assertSee('bKash')->assertSee('Card')->assertSee('Test Mart')->assertSee('৳80.00');

        $csv = $this->actingAs($admin)->get('/admin/reports/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('Merchant code', $csv);
        $this->assertStringContainsString($m->merchant_code, $csv);
        $this->assertStringContainsString('4000', $csv);

        $this->actingAs($this->makeUser(User::STAFF))->get('/staff/reports')->assertNotFound();
        $this->actingAs($this->makeUser(User::ACCOUNTS))->get('/accounts/reports')->assertNotFound();
    }

    public function test_sensitive_changes_land_in_the_audit_log_with_the_actor(): void
    {
        $admin = $this->makeUser(User::ADMIN);
        $m = $this->makeMerchant();

        $this->actingAs($admin)->post("/admin/merchants/{$m->id}/review", ['action' => 'suspend', 'note' => 'Chargebacks']);

        $log = AuditLog::where('action', 'merchant.suspended')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertStringContainsString('Test Mart', $log->summary);
        $this->assertStringContainsString('approved → suspended', $log->summary);
        $this->assertStringContainsString('Chargebacks', $log->summary);
        $this->assertSame('Merchant', $log->subject_type);

        $m->update(['mdr_percent' => 1.5]);
        $this->assertTrue(AuditLog::where('action', 'merchant.mdr_changed')->exists());
    }

    public function test_settlement_refund_and_user_changes_are_audited(): void
    {
        $accounts = $this->makeUser(User::ACCOUNTS);
        $m = $this->makeMerchant();
        $m->update(['bank_account_no' => '123456']);
        $txn = $this->pay($m, 1000);
        $settlement = app(SettlementService::class)->generate($m, now()->endOfDay());
        $this->assertTrue(AuditLog::where('action', 'settlement.generated')->exists());

        $this->actingAs($accounts)->post("/accounts/settlements/{$settlement->id}/approve");
        $this->assertSame($accounts->id, AuditLog::where('action', 'settlement.approved')->firstOrFail()->user_id);

        $this->actingAs($accounts)->post("/accounts/settlements/{$settlement->id}/hold", ['hold_reason' => 'Name mismatch']);
        $this->assertStringContainsString('Name mismatch', AuditLog::where('action', 'settlement.held')->firstOrFail()->summary);

        $staff = $this->makeUser(User::STAFF);
        $this->assertTrue(AuditLog::where('action', 'user.created')->where('summary', 'like', '%'.$staff->email.'%')->exists());
        $staff->update(['is_active' => false]);
        $this->assertTrue(AuditLog::where('action', 'user.deactivated')->exists());
    }

    public function test_api_key_rotation_is_logged_without_leaking_the_key(): void
    {
        [$plain, $prefix, $hash] = ApiClient::issueKey();
        $client = ApiClient::create(['name' => 'Acme Pay', 'key_prefix' => $prefix, 'key_hash' => $hash, 'scopes' => ['qr:create']]);

        [$newPlain, $newPrefix, $newHash] = ApiClient::issueKey();
        $client->update(['key_prefix' => $newPrefix, 'key_hash' => $newHash]);
        $client->update(['is_active' => false]);

        $this->assertTrue(AuditLog::where('action', 'api_client.created')->exists());
        $rotated = AuditLog::where('action', 'api_client.key_rotated')->firstOrFail();
        $this->assertStringNotContainsString($newHash, json_encode($rotated->toArray()));
        $this->assertStringNotContainsString($newPlain, json_encode($rotated->toArray()));
        $this->assertTrue(AuditLog::where('action', 'api_client.revoked')->exists());
    }

    public function test_sign_ins_and_failures_are_audited(): void
    {
        $this->makeUser(User::STAFF, 'ops@example.test');

        $this->post('/login', ['email' => 'ops@example.test', 'password' => 'wrong']);
        $this->post('/login', ['email' => 'ops@example.test', 'password' => 'password']);

        $failed = AuditLog::where('action', 'auth.failed')->firstOrFail();
        $this->assertStringContainsString('ops@example.test', $failed->summary);
        $this->assertStringNotContainsString('wrong', json_encode($failed->toArray()));
        $this->assertTrue(AuditLog::where('action', 'auth.login')->exists());
    }

    public function test_audit_log_page_is_admin_only_and_filterable(): void
    {
        $admin = $this->makeUser(User::ADMIN);
        $m = $this->makeMerchant();
        $this->actingAs($admin)->post("/admin/merchants/{$m->id}/review", ['action' => 'suspend', 'note' => 'Review']);

        $this->actingAs($admin)->get('/admin/audit-log')->assertOk()->assertSee('merchant.suspended')->assertSee('Test Mart');
        $this->actingAs($admin)->get('/admin/audit-log?area=merchant')->assertSee('merchant.suspended')->assertDontSee('auth.login');
        $this->actingAs($admin)->get('/admin/audit-log?q=Chargeback-not-present')->assertSee('Nothing recorded');

        foreach ([User::STAFF, User::MANAGER, User::OFFICER, User::ACCOUNTS, User::MERCHANT] as $role) {
            $this->actingAs($this->makeUser($role))->get('/admin/audit-log')->assertForbidden();
        }
    }

    public function test_status_pill_warns_when_partner_webhooks_are_failing(): void
    {
        $client = ApiClient::create(['name' => 'Acme', 'key_prefix' => 'x', 'key_hash' => hash('sha256', 'z'), 'scopes' => ['qr:read']]);
        WebhookDelivery::create(['api_client_id' => $client->id, 'event' => 'payment.failed', 'payload' => [], 'status' => 'failed']);

        $this->actingAs($this->makeUser(User::ADMIN))->get('/admin')->assertOk()->assertSee('Needs attention')->assertDontSee('System online');
    }
}
