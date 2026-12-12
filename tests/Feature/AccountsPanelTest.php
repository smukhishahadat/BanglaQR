<?php

namespace Tests\Feature;

use App\Models\Merchant;
use App\Models\Refund;
use App\Models\Settlement;
use App\Models\Transaction;
use App\Models\User;
use App\Services\PaymentService;
use App\Services\RefundService;
use App\Services\SettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesMerchants;
use Tests\TestCase;

class AccountsPanelTest extends TestCase
{
    use MakesMerchants, RefreshDatabase;

    /** An approved merchant with a bank account, 2% MDR. */
    private function merchant(string $status = Merchant::APPROVED): Merchant
    {
        $m = $this->makeMerchant($status, 2.0);
        $m->update(['bank_name' => 'Sonali Bank', 'bank_account_name' => 'Test Mart', 'bank_account_no' => '1234567890']);

        return $m;
    }

    private function pay(Merchant $m, float $amount, string $status = 'success'): Transaction
    {
        return app(PaymentService::class)->record($m, ['psp_ref' => 'T'.uniqid(), 'amount' => $amount, 'channel' => 'bkash', 'status' => $status]);
    }

    private function settle(Merchant $m, ?User $by = null): ?Settlement
    {
        return app(SettlementService::class)->generate($m, now()->endOfDay(), $by?->id);
    }

    public function test_only_accounts_reach_the_accounts_panel(): void
    {
        $accounts = $this->makeUser(User::ACCOUNTS);

        foreach (['/accounts', '/accounts/settlements', '/accounts/refunds', '/accounts/transactions', '/accounts/merchants'] as $url) {
            $this->actingAs($accounts)->get($url)->assertOk();
        }
        foreach (['/admin', '/officer', '/staff', '/manager'] as $url) {
            $this->actingAs($accounts)->get($url)->assertForbidden();
        }
        foreach ([User::STAFF, User::OFFICER, User::MANAGER, User::CUSTOMER] as $role) {
            $this->actingAs($this->makeUser($role))->get('/accounts')->assertForbidden();
        }
    }

    public function test_settlement_must_be_approved_before_it_can_be_paid(): void
    {
        $accounts = $this->makeUser(User::ACCOUNTS);
        $m = $this->merchant();
        $this->pay($m, 1000);
        $s = $this->settle($m, $this->makeUser(User::OFFICER));

        $this->actingAs($accounts)->get("/accounts/settlements/{$s->id}")->assertOk()->assertSee('Approve for payout');

        $this->actingAs($accounts)->post("/accounts/settlements/{$s->id}/pay", ['bank_reference' => 'EFT-1'])->assertSessionHasErrors('bank_reference');
        $this->assertSame(Settlement::PENDING, $s->fresh()->status);

        $this->actingAs($accounts)->post("/accounts/settlements/{$s->id}/approve")->assertSessionHasNoErrors();
        $s->refresh();
        $this->assertSame(Settlement::APPROVED, $s->status);
        $this->assertSame($accounts->id, $s->approved_by);

        $this->actingAs($accounts)->post("/accounts/settlements/{$s->id}/pay", [])->assertSessionHasErrors('bank_reference');
        $this->actingAs($accounts)->post("/accounts/settlements/{$s->id}/pay", ['bank_reference' => 'EFT-1001'])->assertSessionHasNoErrors();

        $s->refresh();
        $this->assertSame(Settlement::PAID, $s->status);
        $this->assertSame('EFT-1001', $s->bank_reference);
        $this->assertSame($accounts->id, $s->processed_by);

        $this->actingAs($accounts)->post("/accounts/settlements/{$s->id}/approve")->assertSessionHasErrors('action');
    }

    public function test_the_person_who_generated_a_batch_cannot_approve_it(): void
    {
        $admin = $this->makeUser(User::ADMIN);
        $m = $this->merchant();
        $this->pay($m, 500);
        $s = $this->settle($m, $admin);

        $this->actingAs($admin)->post("/admin/settlements/{$s->id}/approve")->assertSessionHasErrors('action');
        $this->assertSame(Settlement::PENDING, $s->fresh()->status);

        $this->actingAs($this->makeUser(User::ACCOUNTS))->post("/accounts/settlements/{$s->id}/approve")->assertSessionHasNoErrors();
        $this->assertSame(Settlement::APPROVED, $s->fresh()->status);
    }

    public function test_hold_needs_a_reason_blocks_payment_and_can_be_released(): void
    {
        $accounts = $this->makeUser(User::ACCOUNTS);
        $m = $this->merchant();
        $this->pay($m, 500);
        $s = $this->settle($m);
        $this->actingAs($accounts)->post("/accounts/settlements/{$s->id}/approve");

        $this->actingAs($accounts)->post("/accounts/settlements/{$s->id}/hold", [])->assertSessionHasErrors('hold_reason');
        $this->actingAs($accounts)->post("/accounts/settlements/{$s->id}/hold", ['hold_reason' => 'Name mismatch'])->assertSessionHasNoErrors();

        $s->refresh();
        $this->assertSame(Settlement::HELD, $s->status);
        $this->assertNull($s->approved_by, 'approval is cleared by a hold');
        $this->actingAs($accounts)->post("/accounts/settlements/{$s->id}/pay", ['bank_reference' => 'X'])->assertSessionHasErrors('bank_reference');

        $this->actingAs($accounts)->post("/accounts/settlements/{$s->id}/release")->assertSessionHasNoErrors();
        $this->assertSame(Settlement::PENDING, $s->fresh()->status);
    }

    public function test_money_does_not_move_to_a_suspended_merchant_or_one_without_a_bank_account(): void
    {
        $accounts = $this->makeUser(User::ACCOUNTS);
        $m = $this->merchant();
        $this->pay($m, 500);
        $s = $this->settle($m);

        $m->update(['status' => Merchant::SUSPENDED]);
        $this->actingAs($accounts)->post("/accounts/settlements/{$s->id}/approve")->assertSessionHasErrors('action');

        $m->update(['status' => Merchant::APPROVED, 'bank_account_no' => null]);
        $this->actingAs($accounts)->post("/accounts/settlements/{$s->id}/approve")->assertSessionHasErrors('action');
        $this->assertSame(Settlement::PENDING, $s->fresh()->status);
    }

    public function test_staff_and_officers_have_no_approve_or_pay_routes(): void
    {
        $s = $this->settle(tap($this->merchant(), fn ($m) => $this->pay($m, 500)));

        foreach (['/staff' => User::STAFF, '/officer' => User::OFFICER] as $prefix => $role) {
            $this->actingAs($this->makeUser($role))->post("{$prefix}/settlements/{$s->id}/approve")->assertNotFound();
            $this->actingAs($this->makeUser($role))->post("{$prefix}/settlements/{$s->id}/pay", ['bank_reference' => 'X'])->assertNotFound();
        }
    }

    public function test_payout_file_lists_only_approved_batches(): void
    {
        $accounts = $this->makeUser(User::ACCOUNTS);
        $approved = $this->settle(tap($this->merchant(), fn ($m) => $this->pay($m, 500)));
        $pending = $this->settle(tap($this->merchant(), fn ($m) => $this->pay($m, 700)));
        $this->actingAs($accounts)->post("/accounts/settlements/{$approved->id}/approve");

        $csv = $this->actingAs($accounts)->get('/accounts/settlements/export')->assertOk()->streamedContent();

        $this->assertStringContainsString($approved->reference, $csv);
        $this->assertStringContainsString('1234567890', $csv);
        $this->assertStringNotContainsString($pending->reference, $csv);
    }

    public function test_merchant_requests_a_refund_and_the_mdr_share_comes_back(): void
    {
        $m = $this->merchant();
        $txn = $this->pay($m, 1000);   // MDR 20

        $this->actingAs($m->user)->post('/customer/refunds', ['transaction_id' => $txn->id, 'amount' => 500, 'reason' => 'Item returned'])->assertSessionHasNoErrors();

        $r = Refund::firstOrFail();
        $this->assertSame(Refund::REQUESTED, $r->status);
        $this->assertSame('merchant', $r->requested_via);
        $this->assertSame('500.00', (string) $r->amount);
        $this->assertSame('10.00', (string) $r->mdr_returned);
        $this->assertSame('490.00', (string) $r->merchant_debit);

        $this->actingAs($m->user)->get('/customer/refunds')->assertOk()->assertSee($r->reference);
        $this->actingAs($m->user)->get('/customer/transactions')->assertOk()->assertSee('Refund');
    }

    public function test_refunds_cannot_exceed_the_payment_and_rejected_ones_free_the_amount(): void
    {
        $accounts = $this->makeUser(User::ACCOUNTS);
        $m = $this->merchant();
        $txn = $this->pay($m, 1000);
        $ask = fn ($amount) => $this->actingAs($m->user)->post('/customer/refunds', ['transaction_id' => $txn->id, 'amount' => $amount, 'reason' => 'x']);

        $ask(600)->assertSessionHasNoErrors();
        $ask(500)->assertSessionHasErrors('amount');
        $this->assertSame(1, Refund::count());

        $this->actingAs($accounts)->post('/accounts/refunds/'.Refund::first()->id.'/decide', ['action' => 'reject', 'note' => 'Not eligible']);
        $ask(1000)->assertSessionHasNoErrors();
        $this->assertSame(2, Refund::count());
    }

    public function test_refund_rules_window_status_and_ownership(): void
    {
        $m = $this->merchant();
        $old = $this->pay($m, 500);
        $old->update(['paid_at' => now()->subDays(45)]);
        $failed = $this->pay($m, 500, 'failed');
        $other = $this->pay($this->merchant(), 500);

        $post = fn ($t) => $this->actingAs($m->user)->post('/customer/refunds', ['transaction_id' => $t->id, 'amount' => 100, 'reason' => 'x']);

        $post($old)->assertSessionHasErrors('amount');
        $post($failed)->assertSessionHasErrors('amount');
        $post($other)->assertNotFound();
        $this->assertSame(0, Refund::count());
    }

    public function test_accounts_approves_rejects_and_completes_refunds(): void
    {
        $accounts = $this->makeUser(User::ACCOUNTS);
        $m = $this->merchant();
        $a = app(RefundService::class)->request($this->pay($m, 1000), 400, 'Returned', $m->user, 'merchant');
        $b = app(RefundService::class)->request($this->pay($m, 1000), 400, 'Duplicate', $m->user, 'merchant');

        $this->actingAs($accounts)->get("/accounts/refunds/{$a->id}")->assertOk()->assertSee('Approve');

        $this->actingAs($accounts)->post("/accounts/refunds/{$b->id}/decide", ['action' => 'reject'])->assertSessionHasErrors('action');
        $this->actingAs($accounts)->post("/accounts/refunds/{$b->id}/decide", ['action' => 'reject', 'note' => 'Policy'])->assertSessionHasNoErrors();
        $this->assertSame(Refund::REJECTED, $b->fresh()->status);

        $this->actingAs($accounts)->post("/accounts/refunds/{$a->id}/complete", ['psp_refund_ref' => 'RF1'])->assertSessionHasErrors('psp_refund_ref'); // not approved yet
        $this->actingAs($accounts)->post("/accounts/refunds/{$a->id}/decide", ['action' => 'approve'])->assertSessionHasNoErrors();
        $this->actingAs($accounts)->post("/accounts/refunds/{$a->id}/complete", [])->assertSessionHasErrors('psp_refund_ref');
        $this->actingAs($accounts)->post("/accounts/refunds/{$a->id}/complete", ['psp_refund_ref' => 'RF1'])->assertSessionHasNoErrors();

        $a->refresh();
        $this->assertSame(Refund::REFUNDED, $a->status);
        $this->assertSame('RF1', $a->psp_refund_ref);
        $this->assertSame($accounts->id, $a->refunded_by);

        $this->actingAs($accounts)->post("/accounts/refunds/{$a->id}/decide", ['action' => 'approve'])->assertSessionHasErrors('action'); // already decided
    }

    public function test_nobody_decides_a_refund_they_raised(): void
    {
        $accounts = $this->makeUser(User::ACCOUNTS);
        $txn = $this->pay($this->merchant(), 1000);

        $this->actingAs($accounts)->post('/accounts/refunds', ['transaction_id' => $txn->id, 'amount' => 100, 'reason' => 'Raised by accounts'])->assertSessionHasNoErrors();
        $r = Refund::firstOrFail();

        $this->actingAs($accounts)->post("/accounts/refunds/{$r->id}/decide", ['action' => 'approve'])->assertSessionHasErrors('action');
        $this->assertSame(Refund::REQUESTED, $r->fresh()->status);

        $this->actingAs($this->makeUser(User::ACCOUNTS))->post("/accounts/refunds/{$r->id}/decide", ['action' => 'approve'])->assertSessionHasNoErrors();
    }

    public function test_back_office_can_raise_refunds_but_not_decide_them(): void
    {
        $staff = $this->makeUser(User::STAFF);
        $txn = $this->pay($this->merchant(), 1000);

        $this->actingAs($staff)->get('/staff/refunds/create?reference='.$txn->psp_ref)->assertOk()->assertSee($txn->psp_ref);
        $this->actingAs($staff)->post('/staff/refunds', ['transaction_id' => $txn->id, 'amount' => 250, 'reason' => 'Customer complaint'])->assertRedirect('/staff/refunds');

        $r = Refund::firstOrFail();
        $this->assertSame('backoffice', $r->requested_via);
        $this->assertSame($staff->id, $r->requested_by);

        $this->actingAs($staff)->get('/staff/refunds')->assertOk()->assertSee($r->reference);
        $this->actingAs($staff)->get("/staff/refunds/{$r->id}")->assertNotFound();
        $this->actingAs($staff)->post("/staff/refunds/{$r->id}/decide", ['action' => 'approve'])->assertNotFound();
    }

    public function test_approved_refunds_are_recovered_from_the_next_settlement(): void
    {
        $accounts = $this->makeUser(User::ACCOUNTS);
        $m = $this->merchant();
        $txn = $this->pay($m, 1000);   // net 980
        $this->pay($m, 1000);          // net 980

        $pending = app(RefundService::class)->request($txn, 300, 'Not yet decided', $m->user, 'merchant');
        $approved = app(RefundService::class)->request($txn, 500, 'Approved', $m->user, 'merchant');   // debit 490
        app(RefundService::class)->decide($approved, 'approve', $accounts, null);

        $s = $this->settle($m);

        $this->assertSame('1960.00', number_format((float) $s->gross_amount - (float) $s->mdr_amount, 2, '.', ''), 'transaction net before refunds');
        $this->assertSame('490.00', (string) $s->refund_amount);
        $this->assertSame('1470.00', (string) $s->net_amount, '1960 txn net - 490 refund recovery');
        $this->assertSame($s->id, $approved->fresh()->settlement_id);
        $this->assertNull($pending->fresh()->settlement_id, 'undecided refunds are not recovered');
    }

    public function test_refunds_larger_than_the_batch_carry_forward(): void
    {
        $accounts = $this->makeUser(User::ACCOUNTS);
        $m = $this->merchant();
        $first = $this->pay($m, 1000);          // net 980
        $s1 = $this->settle($m);
        $this->assertSame('980.00', (string) $s1->net_amount);

        $refund = app(RefundService::class)->request($first, 1000, 'Full refund after settlement', $m->user, 'merchant'); // debit 980
        app(RefundService::class)->decide($refund, 'approve', $accounts, null);

        $this->pay($m, 100);                     // net 98: smaller than the 980 owed
        $this->assertNull($this->settle($m), 'carried forward');
        $this->assertNull($refund->fresh()->settlement_id);
        $this->assertSame(0, Settlement::where('id', '!=', $s1->id)->count());

        $this->pay($m, 1000);                    // net 980 -> 98 + 980 - 980 = 98
        $s2 = $this->settle($m);

        $this->assertNotNull($s2);
        $this->assertSame('98.00', (string) $s2->net_amount);
        $this->assertSame('980.00', (string) $s2->refund_amount);
        $this->assertSame($s2->id, $refund->fresh()->settlement_id);
    }

    public function test_admin_can_create_accounts_manager_accounts(): void
    {
        $this->actingAs($this->makeUser(User::ADMIN))->post('/admin/staff', [
            'name' => 'New Accountant', 'email' => 'acct@example.test', 'role' => 'accounts',
            'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
        ])->assertRedirect('/admin/staff');

        $this->assertSame(User::ACCOUNTS, User::where('email', 'acct@example.test')->value('role'));
    }
}
