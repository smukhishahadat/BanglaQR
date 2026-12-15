<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Dispute;
use App\Models\Merchant;
use App\Models\PaymentAccount;
use App\Models\Refund;
use App\Models\Transaction;
use App\Models\User;
use App\Services\PaymentService;
use App\Services\QrIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\MakesMerchants;
use Tests\TestCase;

/** The customer portal: people who pay merchants. (Merchant owners have their own portal at /merchant.) */
class CustomerPortalTest extends TestCase
{
    use MakesMerchants, RefreshDatabase;

    private function customer(array $profile = []): User
    {
        $u = User::create(['name' => 'Rahim Uddin', 'email' => 'c'.uniqid().'@example.test', 'phone' => '01711482482', 'password' => 'password', 'role' => User::CUSTOMER]);
        $u->profile()->create($profile + ['monthly_limit' => 50000, 'per_payment_limit' => 20000, 'pin_hash' => Hash::make('1234')]);

        return $u;
    }

    private function account(User $u, array $over = []): PaymentAccount
    {
        return $u->paymentAccounts()->create($over + [
            'type' => 'wallet', 'provider' => 'bKash', 'channel' => 'bkash', 'label' => 'Mobile wallet', 'holder_name' => $u->name,
            'last4' => '2482', 'is_default' => true, 'status' => 'active', 'verified_at' => now(),
        ]);
    }

    /** @return array{0:Merchant,1:\App\Models\QrCode} */
    private function shop(string $mcc = '5411'): array
    {
        $m = $this->makeMerchant();
        $m->update(['mcc' => $mcc, 'business_name' => 'Shop '.$mcc]);

        return [$m, app(QrIssuer::class)->issue($m, 'static', 'Counter')];
    }

    private function record(User $u, PaymentAccount $a, Merchant $m, float $amount, array $over = []): Transaction
    {
        return app(PaymentService::class)->record($m, $over + [
            'psp_ref' => 'TXN-'.random_int(10000000, 99999999), 'amount' => $amount, 'channel' => $a->channel, 'status' => 'success',
            'customer_id' => $u->id, 'payment_account_id' => $a->id, 'payer_name' => $u->name, 'payer_account' => $a->last4, 'paid_at' => now(),
        ]);
    }

    /** Scan (resolve) then confirm with PIN, as the portal does. */
    private function pay(User $u, PaymentAccount $a, string $code, ?float $amount, string $pin = '1234')
    {
        $this->actingAs($u)->post('/customer/pay/resolve', ['code' => $code]);

        return $this->actingAs($u)->post('/customer/pay', array_filter(['account_id' => $a->id, 'amount' => $amount, 'pin' => $pin], fn ($v) => $v !== null));
    }

    public function test_customers_and_merchants_have_separate_portals(): void
    {
        $customer = $this->customer();
        $merchant = $this->makeMerchant()->user;

        $this->actingAs($customer)->get('/customer')->assertOk();
        $this->actingAs($merchant)->get('/merchant')->assertOk();

        $this->actingAs($customer)->get('/merchant')->assertForbidden();
        $this->actingAs($merchant)->get('/customer')->assertForbidden();
        $this->actingAs($this->makeUser(User::ADMIN))->get('/customer')->assertForbidden();

        $this->post('/login', ['email' => $customer->email, 'password' => 'password'])->assertRedirect('/customer');
        $this->post('/login', ['email' => $merchant->email, 'password' => 'password'])->assertRedirect('/merchant');
    }

    public function test_signing_up_creates_a_customer_with_default_limits(): void
    {
        $this->post('/register/customer', [
            'name' => 'Salma Akter', 'email' => 'salma@example.test', 'phone' => '01812345678', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
        ])->assertRedirect('/customer');

        $u = User::where('email', 'salma@example.test')->firstOrFail();
        $this->assertSame(User::CUSTOMER, $u->role);
        $this->assertSame('50000.00', (string) $u->profile->monthly_limit);
        $this->assertSame('20000.00', (string) $u->profile->per_payment_limit);
        $this->assertFalse($u->profile->hasPin());
        $this->assertAuthenticatedAs($u);
    }

    public function test_the_shell_matches_the_customer_design(): void
    {
        $this->actingAs($this->customer())->get('/customer')->assertOk()
            ->assertSee('Customer Portal')->assertSee('My payments')
            ->assertSee('Home')->assertSee('Scan &amp; Pay', false)->assertSee('Payment History')->assertSee('Saved Merchants')
            ->assertSee('Linked Accounts')->assertSee('Limits &amp; Security', false)->assertSee('Disputes')->assertSee('Support')
            ->assertSee('Search payments or merchants')->assertSee('01XXX-XXX482')->assertSee('Download statement')
            ->assertSee('Spending by category')->assertSee('Payment history')->assertDontSee('System online');
    }

    public function test_dashboard_kpis_and_category_breakdown(): void
    {
        $u = $this->customer();
        $a = $this->account($u);
        $u->paymentAccounts()->create(['type' => 'bank', 'provider' => 'Sonali Bank', 'channel' => 'bank_app', 'label' => 'Bank account A', 'holder_name' => 'x', 'last4' => '4821', 'status' => 'pending']);

        foreach ([['5411', 420], ['5812', 270], ['4121', 170], ['5999', 140]] as [$mcc, $amount]) {
            [$m] = $this->shop($mcc);
            $this->record($u, $a, $m, $amount);
        }

        $this->actingAs($u)->get('/customer')->assertOk()
            ->assertSee('৳1,000')->assertSee('Limit ৳50,000')
            ->assertSee('4 merchants')->assertSee('1 wallet · 1 bank')
            ->assertSee('Groceries · 42%')->assertSee('Food &amp; dining · 27%', false)->assertSee('Transport · 17%')->assertSee('Other · 14%')
            ->assertSee('Verify')->assertSee('Default');
    }

    public function test_new_accounts_must_be_verified_and_only_the_last_four_digits_are_kept(): void
    {
        $u = $this->customer();

        $this->actingAs($u)->post('/customer/accounts', ['type' => 'wallet', 'provider' => 'bkash', 'holder_name' => 'Rahim Uddin', 'number' => '01711482482'])->assertSessionHasNoErrors();

        $a = PaymentAccount::firstOrFail();
        $this->assertSame('bKash', $a->provider);
        $this->assertSame('bkash', $a->channel);
        $this->assertSame('2482', $a->last4);
        $this->assertSame('pending', $a->status);
        $this->assertStringNotContainsString('01711482482', json_encode(PaymentAccount::first()->getAttributes()));

        $code = session('demo_code')['code'];
        $this->actingAs($u)->post("/customer/accounts/{$a->id}/verify", ['code' => $code === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code');
        $this->assertSame('pending', $a->fresh()->status);

        $this->actingAs($u)->post("/customer/accounts/{$a->id}/verify", ['code' => $code])->assertSessionHasNoErrors();
        $a->refresh();
        $this->assertSame('active', $a->status);
        $this->assertTrue($a->is_default, 'the first verified account becomes the default');
        $this->assertNull($a->verification_hash);
    }

    public function test_account_rules_labels_duplicates_limits_and_ownership(): void
    {
        $u = $this->customer();
        $add = fn (array $o = []) => $this->actingAs($u)->post('/customer/accounts', $o + ['type' => 'bank', 'provider' => 'Sonali Bank', 'holder_name' => 'R U', 'number' => '1000234821']);

        $add()->assertSessionHasNoErrors();
        $add(['number' => '2000117730'])->assertSessionHasNoErrors();
        $this->assertSame(['Bank account A', 'Bank account B'], PaymentAccount::orderBy('id')->pluck('label')->all());

        $add()->assertSessionHasErrors('number');                                              // duplicate
        $add(['type' => 'wallet', 'provider' => 'paypal'])->assertSessionHasErrors('provider'); // not a listed wallet
        $add(['number' => 'abc'])->assertSessionHasErrors('number');

        foreach (['3000111111', '4000222222', '5000333333'] as $n) {
            $add(['number' => $n]);
        }
        $this->assertSame(5, $u->paymentAccounts()->count());
        $add(['number' => '6000444444'])->assertSessionHasErrors('number');                    // limit of five

        $other = $this->customer();
        $this->actingAs($other)->post('/customer/accounts/'.PaymentAccount::first()->id.'/verify', ['code' => '123456'])->assertNotFound();

        config(['bangla_qr.customer.demo_verification' => false]);
        $this->actingAs($other)->post('/customer/accounts', ['type' => 'bank', 'provider' => 'City Bank', 'holder_name' => 'x', 'number' => '9000555555'])->assertSessionHasErrors('account');
    }

    public function test_default_can_be_switched_and_removing_it_promotes_another(): void
    {
        $u = $this->customer();
        $a = $this->account($u);
        $b = $this->account($u, ['label' => 'Bank account A', 'type' => 'bank', 'provider' => 'Sonali', 'channel' => 'bank_app', 'last4' => '4821', 'is_default' => false]);
        $pending = $this->account($u, ['label' => 'Bank account B', 'last4' => '7730', 'is_default' => false, 'status' => 'pending']);

        $this->actingAs($u)->patch("/customer/accounts/{$pending->id}/default")->assertSessionHasErrors('account');
        $this->actingAs($u)->patch("/customer/accounts/{$b->id}/default")->assertSessionHasNoErrors();
        $this->assertTrue($b->fresh()->is_default);
        $this->assertFalse($a->fresh()->is_default);

        $this->actingAs($u)->delete("/customer/accounts/{$b->id}");
        $this->assertTrue($a->fresh()->is_default, 'another verified account takes over as default');
    }

    public function test_scan_and_pay_end_to_end(): void
    {
        $u = $this->customer();
        $a = $this->account($u);
        [$m, $qr] = $this->shop();

        $this->actingAs($u)->post('/customer/pay/resolve', ['code' => $qr->displayId()])->assertRedirect('/customer/pay/confirm');
        $this->actingAs($u)->get('/customer/pay/confirm')->assertOk()->assertSee($m->business_name)->assertSee($qr->displayId());

        $res = $this->actingAs($u)->post('/customer/pay', ['account_id' => $a->id, 'amount' => 250, 'pin' => '1234']);

        $t = Transaction::firstOrFail();
        $res->assertRedirect("/customer/payments/{$t->id}");
        $this->assertSame($u->id, $t->customer_id);
        $this->assertSame($a->id, $t->payment_account_id);
        $this->assertSame($qr->id, $t->qr_code_id);
        $this->assertSame('bkash', $t->channel);
        $this->assertSame('250.00', (string) $t->amount);
        $this->assertSame('5.00', (string) $t->mdr_amount);      // the 2% MDR set on the merchant still applies
        $this->assertStringStartsWith('TXN-', $t->psp_ref);

        $this->actingAs($u)->get("/customer/payments/{$t->id}")->assertOk()->assertSee('৳250.00')->assertSee($t->psp_ref)->assertSee('Mobile wallet');
        $this->actingAs($u)->get('/customer/pay/confirm')->assertRedirect('/customer/pay');   // the scan is consumed
    }

    public function test_every_scan_format_resolves(): void
    {
        $u = $this->customer();
        $this->account($u);
        [$m, $static] = $this->shop();
        $dynamic = app(QrIssuer::class)->issue($m, 'dynamic', 'Bill', 300.0, 30);

        foreach ([$static->displayId(), strtolower($static->displayId()), $static->public_id, $static->payload, $dynamic->reference, $dynamic->payload] as $code) {
            $this->actingAs($u)->post('/customer/pay/resolve', ['code' => $code])->assertRedirect('/customer/pay/confirm');
        }

        $this->actingAs($u)->post('/customer/pay/resolve', ['code' => substr($static->payload, 0, -4).'0000'])->assertSessionHasErrors('code');
        $this->actingAs($u)->post('/customer/pay/resolve', ['code' => 'hello world'])->assertSessionHasErrors('code');
        $this->actingAs($u)->post('/customer/pay/resolve', ['code' => 'BQR-9999999'])->assertSessionHasErrors('code');
    }

    public function test_a_bill_qr_has_a_fixed_amount_and_can_be_paid_once(): void
    {
        $u = $this->customer();
        $a = $this->account($u);
        [$m] = $this->shop();
        $bill = app(QrIssuer::class)->issue($m, 'dynamic', 'Bill', 300.0, 30);

        $this->pay($u, $a, $bill->reference, 1.0)->assertSessionHasNoErrors();   // the tampered amount is ignored

        $t = Transaction::firstOrFail();
        $this->assertSame('300.00', (string) $t->amount);
        $this->assertSame('used', $bill->fresh()->status);

        $this->actingAs($u)->post('/customer/pay/resolve', ['code' => $bill->reference])->assertSessionHasErrors('code');
    }

    public function test_unusable_qr_codes_are_refused_with_a_reason(): void
    {
        $u = $this->customer();
        $this->account($u);
        [$m, $qr] = $this->shop();
        $expired = app(QrIssuer::class)->issue($m, 'dynamic', 'Old', 100.0, 5);
        $expired->update(['expires_at' => now()->subMinute()]);
        $explain = function (string $code) use ($u) {
            $this->actingAs($u)->post('/customer/pay/resolve', ['code' => $code])->assertSessionHasErrors('code');

            return session('errors')->first('code');
        };

        $this->assertStringContainsString('expired', $explain($expired->reference));

        $qr->update(['status' => 'disabled']);
        $this->assertStringContainsString('switched off', $explain($qr->displayId()));

        $qr->update(['status' => 'active']);
        $m->update(['status' => Merchant::SUSPENDED]);
        $this->assertStringContainsString('not accepting', $explain($qr->displayId()));
    }

    public function test_the_pin_protects_every_payment_and_locks_after_repeated_failures(): void
    {
        $u = $this->customer();
        $a = $this->account($u);
        [, $qr] = $this->shop();

        $this->pay($u, $a, $qr->displayId(), 100, '9999')->assertSessionHasErrors('pay');
        $this->assertSame(0, Transaction::count());
        $this->assertSame(1, $u->profile->fresh()->pin_attempts);
        $this->assertStringContainsString('4 attempts left', session('errors')->first('pay'));

        foreach (range(1, 4) as $i) {
            $this->pay($u, $a, $qr->displayId(), 100, '9999');
        }
        $this->assertStringContainsString('locked', session('errors')->first('pay'));
        $this->assertNotNull($u->profile->fresh()->pin_locked_until);

        $this->pay($u, $a, $qr->displayId(), 100, '1234')->assertSessionHasErrors('pay');   // right PIN, but locked
        $this->assertStringContainsString('Try again in', session('errors')->first('pay'));
        $this->assertSame(0, Transaction::count());

        $this->travel(16)->minutes();
        $this->pay($u, $a, $qr->displayId(), 100, '1234')->assertSessionHasNoErrors();
        $this->assertSame(1, Transaction::count());
        $this->assertSame(0, $u->profile->fresh()->pin_attempts);
    }

    public function test_limits_pause_and_account_status_are_enforced(): void
    {
        $u = $this->customer(['monthly_limit' => 1000, 'per_payment_limit' => 600]);
        $a = $this->account($u);
        $pending = $this->account($u, ['label' => 'Bank account A', 'last4' => '4821', 'is_default' => false, 'status' => 'pending']);
        [, $qr] = $this->shop();
        $why = fn () => session('errors')->first('pay');

        $this->pay($u, $a, $qr->displayId(), 700)->assertSessionHasErrors('pay');
        $this->assertStringContainsString('per-payment limit', $why());

        $this->pay($u, $a, $qr->displayId(), 600)->assertSessionHasNoErrors();
        $this->pay($u, $a, $qr->displayId(), 500)->assertSessionHasErrors('pay');
        $this->assertStringContainsString('monthly limit', $why());
        $this->assertStringContainsString('৳400.00 left', $why());

        $this->pay($u, $pending, $qr->displayId(), 100)->assertSessionHasErrors('pay');
        $this->assertStringContainsString('verified', $why());

        $this->actingAs($u)->post('/customer/security/pause');
        $this->pay($u, $a, $qr->displayId(), 100)->assertSessionHasErrors('pay');
        $this->assertStringContainsString('paused', $why());

        $this->assertSame(1, Transaction::count());
    }

    public function test_paying_needs_a_pin_to_have_been_set(): void
    {
        $u = $this->customer(['pin_hash' => null]);
        $a = $this->account($u);
        [, $qr] = $this->shop();

        $this->pay($u, $a, $qr->displayId(), 100)->assertSessionHasErrors('pay');
        $this->assertStringContainsString('Set a payment PIN', session('errors')->first('pay'));
    }

    public function test_pin_limits_pause_and_password_settings(): void
    {
        $u = $this->customer(['pin_hash' => null]);

        $this->actingAs($u)->put('/customer/security/pin', ['pin' => '4321', 'pin_confirmation' => '9999'])->assertSessionHasErrors('pin');
        $this->actingAs($u)->put('/customer/security/pin', ['pin' => '4321', 'pin_confirmation' => '4321'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('4321', $u->profile->fresh()->pin_hash));

        $this->actingAs($u)->put('/customer/security/pin', ['current_pin' => '0000', 'pin' => '5555', 'pin_confirmation' => '5555'])->assertSessionHasErrors('current_pin');
        $this->actingAs($u)->put('/customer/security/pin', ['current_pin' => '4321', 'pin' => '5555', 'pin_confirmation' => '5555'])->assertSessionHasNoErrors();

        $limits = ['monthly_limit' => 80000, 'per_payment_limit' => 30000];
        $this->actingAs($u)->put('/customer/security/limits', $limits + ['pin' => '0000'])->assertSessionHasErrors('pin');
        $this->actingAs($u)->put('/customer/security/limits', ['monthly_limit' => 1000, 'per_payment_limit' => 5000, 'pin' => '5555'])->assertSessionHasErrors('per_payment_limit');
        $this->actingAs($u)->put('/customer/security/limits', $limits + ['pin' => '5555'])->assertSessionHasNoErrors();
        $this->assertSame('80000.00', (string) $u->profile->fresh()->monthly_limit);

        $this->actingAs($u)->post('/customer/security/pause');
        $this->assertTrue($u->profile->fresh()->payments_paused);
        $this->actingAs($u)->put('/customer/security/pin', ['current_pin' => '5555', 'pin' => '1111', 'pin_confirmation' => '1111'])->assertSessionHasNoErrors();   // still possible while paused
        $this->actingAs($u)->post('/customer/security/pause');
        $this->assertFalse($u->profile->fresh()->payments_paused);

        $this->actingAs($u)->put('/customer/security/password', ['current_password' => 'wrong', 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1'])->assertSessionHasErrors('current_password');
        $this->actingAs($u)->put('/customer/security/password', ['current_password' => 'password', 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('new-secret-1', $u->fresh()->password));
    }

    public function test_history_is_private_filterable_and_downloadable(): void
    {
        $u = $this->customer();
        $other = $this->customer();
        $a = $this->account($u);
        $oa = $this->account($other);
        [$m1] = $this->shop('5411');
        [$m2] = $this->shop('5812');

        $mine = $this->record($u, $a, $m1, 1250, ['psp_ref' => 'TXN-MINE-1']);
        $this->record($u, $a, $m2, 480, ['psp_ref' => 'TXN-FAILED', 'status' => 'failed']);
        $theirs = $this->record($other, $oa, $m1, 999, ['psp_ref' => 'TXN-THEIRS']);

        $this->actingAs($u)->get('/customer/payments')->assertOk()->assertSee('TXN-MINE-1')->assertSee('TXN-FAILED')->assertDontSee('TXN-THEIRS');
        $this->actingAs($u)->get('/customer/payments?status=failed')->assertSee('TXN-FAILED')->assertDontSee('TXN-MINE-1');
        $this->actingAs($u)->get('/customer/payments?q=Shop%205411')->assertSee('TXN-MINE-1')->assertDontSee('TXN-FAILED');
        $this->actingAs($u)->get("/customer/payments/{$theirs->id}")->assertNotFound();

        $this->actingAs($u)->get('/customer/payments/statement')->assertOk()->assertSee('৳1,250.00')->assertSee('TXN-MINE-1');
        $csv = $this->actingAs($u)->get('/customer/payments/statement.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('TXN-MINE-1', $csv);
        $this->assertStringContainsString('Shop 5411', $csv);
        $this->assertStringNotContainsString('TXN-THEIRS', $csv);
        $this->actingAs($u)->get('/customer/payments/statement?month=2019-01')->assertOk()->assertSee('No payments in January 2019');
    }

    public function test_saved_merchants_can_be_paid_without_scanning(): void
    {
        $u = $this->customer();
        $a = $this->account($u);
        [$m, $qr] = $this->shop();
        $t = $this->record($u, $a, $m, 100);

        $this->actingAs($u)->post('/customer/merchants', ['merchant_id' => $m->id])->assertSessionHasNoErrors();
        $this->actingAs($u)->get('/customer/merchants')->assertOk()->assertSee($m->business_name);

        $this->actingAs($u)->get("/customer/pay/merchant/{$m->id}")->assertRedirect('/customer/pay/confirm');
        $this->actingAs($u)->post('/customer/pay', ['account_id' => $a->id, 'amount' => 75, 'pin' => '1234'])->assertSessionHasNoErrors();
        $this->assertSame(2, Transaction::count());

        $this->actingAs($u)->delete("/customer/merchants/{$m->id}");
        $this->assertSame(0, $u->savedMerchants()->count());

        $m->update(['status' => Merchant::SUSPENDED]);
        $this->actingAs($u)->get("/customer/pay/merchant/{$m->id}")->assertSessionHasErrors('merchant');
    }

    public function test_search_only_finds_the_customers_own_activity(): void
    {
        $u = $this->customer();
        $other = $this->customer();
        [$m] = $this->shop('5812');
        $this->record($u, $this->account($u), $m, 100, ['psp_ref' => 'TXN-OWN-1']);
        $this->record($other, $this->account($other), $m, 100, ['psp_ref' => 'TXN-OTHER-1']);

        $this->actingAs($u)->get('/customer/search?q=OWN')->assertOk()->assertSee('TXN-OWN-1')->assertDontSee('TXN-OTHER-1');
        $this->actingAs($u)->get('/customer/search?q=Shop%205812')->assertSee('Shop 5812');
        $this->actingAs($u)->get('/customer/search?q=x')->assertSee('at least two characters');
    }

    public function test_customers_can_dispute_only_their_own_recent_completed_payments(): void
    {
        $u = $this->customer();
        $a = $this->account($u);
        [$m] = $this->shop();
        $ok = $this->record($u, $a, $m, 500);
        $failed = $this->record($u, $a, $m, 500, ['status' => 'failed']);
        $old = $this->record($u, $a, $m, 500, ['paid_at' => now()->subDays(90)]);
        $theirs = $this->record($this->customer(), $this->account($this->customer()), $m, 500);
        $raise = fn ($t, $o = []) => $this->actingAs($u)->post('/customer/disputes', $o + ['transaction_id' => $t->id, 'reason' => 'duplicate', 'details' => 'Charged twice']);

        $raise($failed)->assertSessionHasErrors('dispute');
        $raise($old)->assertSessionHasErrors('dispute');
        $raise($theirs)->assertNotFound();
        $raise($ok, ['reason' => 'because'])->assertSessionHasErrors('reason');
        $this->assertSame(0, Dispute::count());

        $raise($ok)->assertSessionHasNoErrors();
        $d = Dispute::firstOrFail();
        $this->assertSame('open', $d->status);
        $this->assertStringStartsWith('DSP-', $d->reference);
        $this->assertTrue(AuditLog::where('action', 'dispute.opened')->exists());

        $raise($ok)->assertSessionHasErrors('dispute');                  // one at a time
        $this->actingAs($u)->get("/customer/disputes/{$d->id}")->assertOk()->assertSee($d->reference);
        $this->actingAs($u)->get('/customer/disputes')->assertOk()->assertSee($d->reference);
        $this->actingAs($u)->get("/customer/payments/{$ok->id}")->assertSee('Dispute open');
        $this->actingAs($this->customer())->get("/customer/disputes/{$d->id}")->assertNotFound();
        $this->actingAs($u)->get('/customer')->assertSee('Awaiting review');
    }

    public function test_staff_work_a_dispute_and_upholding_it_asks_accounts_for_a_refund(): void
    {
        $u = $this->customer();
        $a = $this->account($u);
        [$m] = $this->shop();
        $txn = $this->record($u, $a, $m, 800);
        $d = Dispute::create(['reference' => 'DSP-T-1', 'transaction_id' => $txn->id, 'user_id' => $u->id, 'merchant_id' => $m->id, 'reason' => 'wrong_amount', 'status' => 'open']);
        $staff = $this->makeUser(User::STAFF);

        $this->actingAs($this->makeUser(User::ADMIN))->get('/admin')->assertSee('1 customer dispute open');
        $this->actingAs($staff)->get('/staff/disputes')->assertOk()->assertSee('DSP-T-1');
        $this->actingAs($staff)->get("/staff/disputes/{$d->id}")->assertOk()->assertSee('Uphold and request refund');

        $this->actingAs($staff)->post("/staff/disputes/{$d->id}/review")->assertSessionHasNoErrors();
        $this->assertSame('under_review', $d->fresh()->status);
        $this->assertSame($staff->id, $d->fresh()->handled_by);
        $this->actingAs($u)->get('/customer')->assertSee('Under review');

        $this->actingAs($staff)->post("/staff/disputes/{$d->id}/refund", ['amount' => 900, 'note' => 'Overcharged'])->assertSessionHasErrors('amount');   // more than was paid
        $this->actingAs($staff)->post("/staff/disputes/{$d->id}/refund", ['amount' => 300])->assertSessionHasErrors('note');
        $this->actingAs($staff)->post("/staff/disputes/{$d->id}/refund", ['amount' => 300, 'note' => 'Overcharged by 300'])->assertSessionHasNoErrors();

        $d->refresh();
        $refund = Refund::firstOrFail();
        $this->assertSame('resolved', $d->status);
        $this->assertSame($refund->id, $d->refund_id);
        $this->assertSame('backoffice', $refund->requested_via);
        $this->assertSame($staff->id, $refund->requested_by);
        $this->assertSame('300.00', (string) $refund->amount);
        $this->assertTrue(AuditLog::where('action', 'dispute.resolved')->exists());

        // Accounts, a different person, decides the refund; the customer then sees it on the dispute.
        $this->actingAs($this->makeUser(User::ACCOUNTS))->post("/accounts/refunds/{$refund->id}/decide", ['action' => 'approve'])->assertSessionHasNoErrors();
        $this->actingAs($u)->get("/customer/disputes/{$d->id}")->assertSee('Overcharged by 300')->assertSee('approved');

        $this->actingAs($staff)->post("/staff/disputes/{$d->id}/reject", ['note' => 'x'])->assertSessionHasErrors('action');   // already closed
    }

    public function test_disputes_can_be_closed_without_a_refund_but_need_a_reason(): void
    {
        $u = $this->customer();
        [$m] = $this->shop();
        $txn = $this->record($u, $this->account($u), $m, 100);
        $mk = fn () => Dispute::create(['reference' => 'DSP-'.uniqid(), 'transaction_id' => $txn->id, 'user_id' => $u->id, 'merchant_id' => $m->id, 'reason' => 'other', 'status' => 'open']);
        $officer = $this->makeUser(User::OFFICER);

        $a = $mk();
        $this->actingAs($officer)->post("/officer/disputes/{$a->id}/reject", [])->assertSessionHasErrors('note');
        $this->actingAs($officer)->post("/officer/disputes/{$a->id}/reject", ['note' => 'Receipt shows the right amount'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $a->fresh()->status);
        $this->actingAs($u)->get("/customer/disputes/{$a->id}")->assertSee('Not upheld')->assertSee('Receipt shows the right amount');

        $b = $mk();
        $this->actingAs($officer)->post("/officer/disputes/{$b->id}/resolve", ['note' => 'Merchant fixed it in store'])->assertSessionHasNoErrors();
        $this->assertSame('resolved', $b->fresh()->status);
        $this->assertNull($b->fresh()->refund_id);
    }

    public function test_only_back_office_roles_handle_disputes(): void
    {
        foreach ([User::ADMIN => '/admin', User::STAFF => '/staff', User::OFFICER => '/officer', User::ACCOUNTS => '/accounts'] as $role => $prefix) {
            $this->actingAs($this->makeUser($role))->get("{$prefix}/disputes")->assertOk();
        }
        $this->actingAs($this->makeUser(User::MANAGER))->get('/manager/disputes')->assertNotFound();
        $this->actingAs($this->customer())->get('/admin/disputes')->assertForbidden();
        $this->actingAs($this->makeMerchant()->user)->get('/staff/disputes')->assertForbidden();
    }
}
