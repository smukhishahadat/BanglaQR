<?php

namespace Tests\Feature;

use App\Models\Cashier;
use App\Models\Merchant;
use App\Models\Outlet;
use App\Models\QrCode;
use App\Models\Refund;
use App\Models\Transaction;
use App\Models\User;
use App\Services\PaymentService;
use App\Services\QrIssuer;
use App\Services\RefundService;
use App\Support\Mask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesMerchants;
use Tests\TestCase;

class MerchantPortalTest extends TestCase
{
    use MakesMerchants, RefreshDatabase;

    private function shop(): Merchant
    {
        $m = $this->makeMerchant();   // Test Mart, 2% MDR
        $m->update(['bank_account_no' => '1000234821']);

        return $m;
    }

    private function pay(Merchant $m, float $amount, $when = null, array $over = []): Transaction
    {
        return app(PaymentService::class)->record($m, $over + [
            'psp_ref' => 'TXN-'.random_int(10000000, 99999999), 'amount' => $amount, 'channel' => 'bkash', 'status' => 'success', 'paid_at' => $when ?? now(),
        ]);
    }

    private function counter(Merchant $m, string $outlet = 'Mirpur 10', string $counter = 'Counter 1'): array
    {
        $o = $m->outlets()->firstOrCreate(['name' => $outlet]);
        $c = $m->cashiers()->create(['outlet_id' => $o->id, 'name' => 'Karim', 'counter' => $counter]);
        $qr = app(QrIssuer::class)->issue($m, 'static', "{$outlet} {$counter}", null, null, null, null, $o->id, $c->id);

        return [$o, $c, $qr];
    }

    public function test_payer_masking(): void
    {
        $this->assertSame('01XXX-XXX482', Mask::payer('01711482482'));
        $this->assertSame('••• 4821', Mask::payer('4821'));
        $this->assertSame('—', Mask::payer(null));
    }

    public function test_the_shell_matches_the_merchant_design(): void
    {
        $m = $this->shop();

        $this->actingAs($m->user)->get('/merchant')->assertOk()
            ->assertSee('Merchant Portal')->assertSee('Welcome back')
            ->assertSee('Test Mart')->assertSee('Verified merchant')
            ->assertSee('<span class="avatar">TM</span>', false)->assertSee('Merchant Test')->assertSee('Owner')
            ->assertSee('My QR Codes')->assertSee('Transactions')->assertSee('Settlements')->assertSee('Refunds')
            ->assertSee('Outlets &amp; Cashiers', false)->assertSee('Reports')->assertSee('Profile &amp; KYC', false)->assertSee('Support')
            ->assertSee('Download statement')->assertSee('Request refund')
            ->assertDontSee('Search merchants')->assertDontSee('System online')->assertDontSee('Outlet:');

        $pending = $this->makeMerchant(Merchant::PENDING);
        $this->actingAs($pending->user)->get('/merchant')->assertOk()->assertDontSee('Verified merchant')->assertSee('Pending');
    }

    public function test_kpis_compare_today_with_yesterday_and_summarise_the_settlement(): void
    {
        $m = $this->shop();
        $accounts = $this->makeUser(User::ACCOUNTS);

        $big = $this->pay($m, 1100);
        $this->pay($m, 400);
        $this->pay($m, 999, null, ['status' => 'failed']);
        $this->pay($m, 1000, now()->subDay()->subMinute());     // yesterday, same time of day

        $approved = app(RefundService::class)->request($big, 100, 'Returned', $m->user, 'merchant');       // MDR share 2 comes back, so 98 is recovered
        app(RefundService::class)->decide($approved, 'approve', $accounts, null);
        app(RefundService::class)->request($big, 50, 'Waiting', $m->user, 'merchant');

        $this->actingAs($m->user)->get('/merchant')->assertOk()
            ->assertSee('৳1,500')->assertSee('+50.0% vs yesterday')->assertSee('Avg ৳750')
            ->assertSee('Next settlement')->assertSee('৳2,500')
            ->assertSee('−৳50')->assertSee('−৳98')->assertSee('৳2,352')->assertSee('ending ••4821')
            ->assertSee('Refunds this week')->assertSee('1 awaiting approval');
    }

    public function test_hourly_chart_highlights_the_peak_hour(): void
    {
        $m = $this->shop();
        $this->pay($m, 100, now()->setTime(9, 30));
        $this->pay($m, 900, now()->setTime(14, 10));
        $this->pay($m, 100, now()->setTime(14, 50));

        $html = $this->actingAs($m->user)->get('/merchant')->assertOk()
            ->assertSee('Sales today by hour')->assertSee('<span>9am</span>', false)->assertSee('<span>1pm</span>', false)->assertSee('<span>5</span>', false)
            ->assertSee('<div class="cbar top" title="2: ৳1,000.00">', false)->getContent();

        $this->assertSame(1, substr_count($html, 'cbar top'));
    }

    public function test_shop_qr_card_and_recent_payments_show_counter_and_masked_payer(): void
    {
        $m = $this->shop();
        [, , $qr] = $this->counter($m);
        $t = $this->pay($m, 1250, null, ['qr_code_id' => $qr->id, 'payer_account' => '01711482482', 'psp_ref' => 'TXN-88412']);

        $this->assertNotNull($t->cashier_id);

        $this->actingAs($m->user)->get('/merchant')->assertOk()
            ->assertSee('My shop QR')->assertSee($qr->displayId())->assertSee('Static QR · Active · Counter 1')
            ->assertSee('Download')->assertSee('Share')->assertSee("/merchant/qr/{$qr->id}?print=1", false)
            ->assertSee('Recent payments')->assertSee('TXN-88412')->assertSee('01XXX-XXX482')->assertSee('Counter 1')->assertSee('৳1,250');
        $this->actingAs($m->user)->get("/merchant/qr/{$qr->id}?print=1")->assertOk()->assertSee("addEventListener('load'", false);
    }

    public function test_payments_are_attributed_to_the_outlet_and_counter_of_the_qr(): void
    {
        $m = $this->shop();
        [$o, $c, $static] = $this->counter($m);
        $bill = app(QrIssuer::class)->issue($m, 'dynamic', 'Bill', 300.0, 30, null, null, $o->id, $c->id);

        $a = $this->pay($m, 100, null, ['qr_code_id' => $static->id]);
        $b = $this->pay($m, 300, null, ['qr_reference' => $bill->reference]);
        $none = $this->pay($m, 50);

        $this->assertSame([$o->id, $c->id], [$a->outlet_id, $a->cashier_id]);
        $this->assertSame([$o->id, $c->id], [$b->outlet_id, $b->cashier_id]);
        $this->assertNull($none->outlet_id);
    }

    public function test_the_outlet_picker_scopes_everything_to_one_outlet(): void
    {
        $m = $this->shop();
        [$a, , $qrA] = $this->counter($m, 'Mirpur 10', 'Counter 1');
        [$b, , $qrB] = $this->counter($m, 'Gulshan 1', 'Counter 1');
        $this->pay($m, 100, null, ['qr_code_id' => $qrA->id, 'psp_ref' => 'TXN-A-1']);
        $this->pay($m, 200, null, ['qr_code_id' => $qrB->id, 'psp_ref' => 'TXN-B-1']);
        $this->pay($m, 50, null, ['psp_ref' => 'TXN-NONE']);

        $this->actingAs($m->user)->get('/merchant')->assertSee('Outlet:', false)->assertSee('All outlets')->assertSee('৳350');

        $this->actingAs($m->user)->post('/merchant/outlets/switch', ['outlet_id' => $a->id])->assertRedirect();
        $this->actingAs($m->user)->get('/merchant')->assertSee('৳100')->assertDontSee('৳350')->assertSee('<b>Mirpur 10</b>', false);
        $this->actingAs($m->user)->get('/merchant/transactions')->assertSee('TXN-A-1')->assertDontSee('TXN-B-1')->assertDontSee('TXN-NONE');
        $this->actingAs($m->user)->get('/merchant/qr')->assertSee('Mirpur 10 Counter 1')->assertDontSee('Gulshan 1 Counter 1');
        $this->actingAs($m->user)->get('/merchant/reports')->assertSee('Mirpur 10');

        $this->actingAs($m->user)->post('/merchant/outlets/switch', ['outlet_id' => ''])->assertRedirect();
        $this->actingAs($m->user)->get('/merchant/transactions')->assertSee('TXN-A-1')->assertSee('TXN-B-1')->assertSee('TXN-NONE');

        $stranger = $this->shop()->outlets()->create(['name' => 'Elsewhere']);
        $this->actingAs($m->user)->post('/merchant/outlets/switch', ['outlet_id' => $stranger->id])->assertNotFound();
    }

    public function test_closing_the_selected_outlet_returns_to_all_outlets(): void
    {
        $m = $this->shop();
        $o = $m->outlets()->create(['name' => 'Mirpur 10']);

        $this->actingAs($m->user)->post('/merchant/outlets/switch', ['outlet_id' => $o->id]);
        $this->actingAs($m->user)->patch("/merchant/outlets/{$o->id}/toggle");

        $this->assertSame('closed', $o->fresh()->status);
        $this->actingAs($m->user)->get('/merchant')->assertDontSee('<b>Mirpur 10</b>', false);
        $this->actingAs($m->user)->post('/merchant/outlets/switch', ['outlet_id' => $o->id])->assertNotFound();   // a closed outlet cannot be picked
    }

    public function test_outlets_and_cashiers_can_be_managed(): void
    {
        $m = $this->shop();
        $u = $m->user;

        $this->actingAs($u)->post('/merchant/outlets', ['name' => 'Mirpur 10', 'address' => 'Section 10'])->assertSessionHasNoErrors();
        $o = Outlet::firstOrFail();
        $this->actingAs($u)->get('/merchant/outlets')->assertOk()->assertSee('Mirpur 10')->assertSee('Section 10');
        $this->actingAs($u)->put("/merchant/outlets/{$o->id}", ['name' => 'Mirpur Ten', 'address' => 'Sec 10'])->assertSessionHasNoErrors();
        $this->assertSame('Mirpur Ten', $o->fresh()->name);

        $add = fn (array $d = []) => $this->actingAs($u)->post('/merchant/cashiers', $d + ['outlet_id' => $o->id, 'name' => 'Karim', 'counter' => 'Counter 1']);
        $add()->assertSessionHasNoErrors();
        $add(['name' => 'Rubina'])->assertSessionHasErrors('counter');                       // counter names are unique within an outlet
        $add(['counter' => 'Counter 2', 'name' => 'Rubina'])->assertSessionHasNoErrors();
        $add(['counter' => ''])->assertSessionHasErrors('counter');
        $this->assertSame(2, Cashier::count());

        $other = $this->shop()->outlets()->create(['name' => 'Not mine']);
        $add(['outlet_id' => $other->id, 'counter' => 'Counter 9'])->assertSessionHasErrors('outlet_id');

        $c = Cashier::first();
        $this->actingAs($u)->patch("/merchant/cashiers/{$c->id}/toggle");
        $this->assertFalse($c->fresh()->is_active);
        $this->actingAs($u)->delete("/merchant/cashiers/{$c->id}");
        $this->assertNull(Cashier::find($c->id), 'a cashier with no history can be deleted');
    }

    public function test_a_cashier_with_history_is_deactivated_not_deleted(): void
    {
        $m = $this->shop();
        [, $c, $qr] = $this->counter($m);
        $this->pay($m, 100, null, ['qr_code_id' => $qr->id]);

        $this->actingAs($m->user)->delete("/merchant/cashiers/{$c->id}")->assertSessionHasNoErrors();

        $this->assertNotNull(Cashier::find($c->id));
        $this->assertFalse($c->fresh()->is_active);
    }

    public function test_merchants_cannot_touch_each_others_outlets_or_cashiers(): void
    {
        $mine = $this->shop();
        $theirs = $this->shop();
        $o = $theirs->outlets()->create(['name' => 'Theirs']);
        $c = $theirs->cashiers()->create(['outlet_id' => $o->id, 'name' => 'X', 'counter' => 'Counter 1']);

        $this->actingAs($mine->user)->put("/merchant/outlets/{$o->id}", ['name' => 'Hijacked'])->assertNotFound();
        $this->actingAs($mine->user)->patch("/merchant/outlets/{$o->id}/toggle")->assertNotFound();
        $this->actingAs($mine->user)->patch("/merchant/cashiers/{$c->id}/toggle")->assertNotFound();
        $this->actingAs($mine->user)->delete("/merchant/cashiers/{$c->id}")->assertNotFound();
        $this->assertSame('Theirs', $o->fresh()->name);
    }

    public function test_a_qr_can_be_assigned_to_a_counter_and_only_to_the_merchants_own(): void
    {
        $m = $this->shop();
        [$a, $ca] = $this->counter($m, 'Mirpur 10', 'Counter 1');
        [$b, $cb] = $this->counter($m, 'Gulshan 1', 'Counter 1');
        $theirs = $this->shop()->outlets()->create(['name' => 'Theirs']);
        $store = fn (array $d) => $this->actingAs($m->user)->post('/merchant/qr', $d + ['type' => 'static', 'label' => 'New']);

        $this->actingAs($m->user)->get('/merchant/qr/create')->assertOk()->assertSee('Mirpur 10 · Counter 1')->assertSee('Gulshan 1 · Counter 1');

        $store(['outlet_id' => $a->id, 'cashier_id' => $ca->id])->assertSessionHasNoErrors();
        $qr = QrCode::latest('id')->first();
        $this->assertSame([$a->id, $ca->id], [$qr->outlet_id, $qr->cashier_id]);

        $store(['cashier_id' => $cb->id])->assertSessionHasNoErrors();                       // a counter implies its outlet
        $this->assertSame($b->id, QrCode::latest('id')->first()->outlet_id);

        $before = QrCode::count();
        $store(['outlet_id' => $a->id, 'cashier_id' => $cb->id])->assertSessionHasErrors('cashier_id');   // counter is at another outlet
        $store(['outlet_id' => $theirs->id])->assertSessionHasErrors('outlet_id');
        $this->assertSame($before, QrCode::count());
    }

    public function test_reports_summarise_a_period_by_counter_and_export_csv(): void
    {
        $m = $this->shop();
        [$o, $c, $qr] = $this->counter($m);
        $this->pay($m, 1000, null, ['qr_code_id' => $qr->id, 'psp_ref' => 'TXN-R-1']);
        $this->pay($m, 3000, null, ['psp_ref' => 'TXN-R-2']);
        $this->pay($m, 500, null, ['status' => 'failed']);
        $this->pay($this->shop(), 9999, null, ['psp_ref' => 'TXN-OTHER']);

        $this->actingAs($m->user)->get('/merchant/reports')->assertOk()
            ->assertSee('৳4,000.00')->assertSee('৳80.00')->assertSee('By counter')->assertSee('Counter 1 · Mirpur 10')->assertSee('Not linked to a counter')->assertSee('By outlet');

        $csv = $this->actingAs($m->user)->get('/merchant/reports/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('TXN-R-1', $csv);
        $this->assertStringContainsString('Mirpur 10', $csv);
        $this->assertStringContainsString('Counter 1', $csv);
        $this->assertStringNotContainsString('TXN-OTHER', $csv);

        $this->actingAs($m->user)->get('/merchant/reports?from=2019-01-01&to=2019-01-31')->assertSee('No payments in this period');
    }

    public function test_transactions_show_the_counter_and_filter_by_it(): void
    {
        $m = $this->shop();
        [, $c1, $q1] = $this->counter($m, 'Mirpur 10', 'Counter 1');
        [, $c2, $q2] = $this->counter($m, 'Mirpur 10', 'Counter 2');
        $this->pay($m, 100, null, ['qr_code_id' => $q1->id, 'psp_ref' => 'TXN-C1']);
        $this->pay($m, 200, null, ['qr_code_id' => $q2->id, 'psp_ref' => 'TXN-C2']);

        $this->actingAs($m->user)->get('/merchant/transactions')->assertSee('<th>Counter</th>', false)->assertSee('TXN-C1')->assertSee('TXN-C2');
        $this->actingAs($m->user)->get("/merchant/transactions?cashier={$c2->id}")->assertSee('TXN-C2')->assertDontSee('TXN-C1');
    }

    public function test_profile_and_kyc_shows_what_has_been_verified(): void
    {
        $m = $this->shop();
        $keys = array_keys(config('bangla_qr.onboarding.kyc'));
        $m->update(['kyc_checks' => [$keys[0] => true]]);

        $this->actingAs($m->user)->get('/merchant/profile')->assertOk()
            ->assertSee('Verification')->assertSee(config('bangla_qr.onboarding.kyc')[$keys[0]])->assertSee('Verified')->assertSee('Pending')
            ->assertSee('Profile &amp; KYC', false)->assertSee('Bank account for settlement');
    }

    public function test_refunds_can_be_requested_by_looking_a_payment_up(): void
    {
        $m = $this->shop();
        $mine = $this->pay($m, 500, null, ['psp_ref' => 'TXN-MINE']);
        $this->pay($this->shop(), 500, null, ['psp_ref' => 'TXN-THEIRS']);
        $u = $m->user;

        $this->actingAs($u)->get('/merchant/refunds/create')->assertOk()->assertSee('Payment reference')->assertSee('TXN-MINE')->assertDontSee('TXN-THEIRS');
        $this->actingAs($u)->get('/merchant/refunds/create?reference=TXN-MINE')->assertOk()->assertSee('Still refundable')->assertSee('৳500.00');
        $this->actingAs($u)->get('/merchant/refunds/create?reference=TXN-THEIRS')->assertOk()->assertSee('No payment with reference TXN-THEIRS')->assertDontSee('Still refundable');
        $this->actingAs($u)->get("/merchant/refunds/create?transaction={$mine->id}")->assertOk()->assertSee('Still refundable');

        $this->actingAs($u)->post('/merchant/refunds', ['transaction_id' => $mine->id, 'amount' => 200, 'reason' => 'Returned'])->assertSessionHasNoErrors();
        $this->assertSame(1, Refund::count());
    }

    public function test_download_statement_and_support(): void
    {
        $m = $this->shop();

        $this->actingAs($m->user)->get('/merchant')->assertSee('/merchant/reports/export?from='.now()->startOfMonth()->toDateString(), false);
        $this->actingAs($m->user)->get('/merchant/support')->assertOk()->assertSee('When do I get paid?')->assertSee('Contact us');
    }

    public function test_the_schedule_label_is_only_shown_when_configured(): void
    {
        $m = $this->shop();

        $this->actingAs($m->user)->get('/merchant')->assertSee('Not scheduled yet');

        config(['bangla_qr.settlement.schedule' => 'Daily, 10:00']);
        $this->actingAs($m->user)->get('/merchant')->assertSee('Daily, 10:00')->assertDontSee('Not scheduled yet');
    }
}
