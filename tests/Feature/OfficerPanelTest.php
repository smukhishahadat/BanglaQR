<?php

namespace Tests\Feature;

use App\Models\Merchant;
use App\Models\Settlement;
use App\Models\Transaction;
use App\Models\User;
use App\Services\PaymentService;
use App\Services\RiskMonitor;
use App\Services\SettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesMerchants;
use Tests\TestCase;

class OfficerPanelTest extends TestCase
{
    use MakesMerchants, RefreshDatabase;

    private function pay(Merchant $m, float $amount, string $status = 'success', ?string $ref = null): Transaction
    {
        return app(PaymentService::class)->record($m, [
            'psp_ref' => $ref ?? 'T'.uniqid(), 'amount' => $amount, 'channel' => 'bkash', 'status' => $status,
        ]);
    }

    public function test_only_officers_reach_the_officer_panel(): void
    {
        $officer = $this->makeUser(User::OFFICER);

        foreach (['/officer', '/officer/exceptions', '/officer/merchants', '/officer/transactions', '/officer/settlements'] as $url) {
            $this->actingAs($officer)->get($url)->assertOk();
        }

        $this->actingAs($officer)->get('/admin')->assertForbidden();
        $this->actingAs($officer)->get('/manager')->assertForbidden();
        $this->actingAs($officer)->get('/staff')->assertForbidden();

        $this->actingAs($this->makeUser(User::STAFF))->get('/officer')->assertForbidden();
        $this->actingAs($this->makeUser(User::MANAGER))->get('/officer')->assertForbidden();
        $this->actingAs($this->makeMerchant()->user)->get('/officer/exceptions')->assertForbidden();
    }

    public function test_officer_can_suspend_and_reactivate_but_not_approve(): void
    {
        $officer = $this->makeUser(User::OFFICER);
        $approved = $this->makeMerchant(Merchant::APPROVED);
        $pending = $this->makeMerchant(Merchant::PENDING);

        $this->actingAs($officer)->post("/officer/merchants/{$approved->id}/review", ['action' => 'suspend'])->assertSessionHasErrors('note');
        $this->actingAs($officer)->post("/officer/merchants/{$approved->id}/review", ['action' => 'suspend', 'note' => 'Failure spike'])->assertSessionHasNoErrors();
        $this->assertSame(Merchant::SUSPENDED, $approved->fresh()->status);

        $this->actingAs($officer)->post("/officer/merchants/{$approved->id}/review", ['action' => 'reactivate'])->assertSessionHasNoErrors();
        $this->assertSame(Merchant::APPROVED, $approved->fresh()->status);

        $this->actingAs($officer)->post("/officer/merchants/{$pending->id}/review", ['action' => 'approve'])->assertForbidden();
        $this->assertSame(Merchant::PENDING, $pending->fresh()->status);
    }

    public function test_decision_buttons_follow_the_role(): void
    {
        $m = $this->makeMerchant(Merchant::APPROVED);

        $this->actingAs($this->makeUser(User::OFFICER))->get("/officer/merchants/{$m->id}")->assertOk()->assertSee('Suspend');
        $this->actingAs($this->makeUser(User::STAFF))->get("/staff/merchants/{$m->id}")->assertOk()->assertDontSee('value="suspend"', false);
    }

    public function test_risk_monitor_flags_failure_spikes_and_high_value_payments(): void
    {
        $spiky = $this->makeMerchant();
        foreach ([1, 2, 3] as $i) {
            $this->pay($spiky, 500, 'failed');
        }
        foreach ([1, 2, 3] as $i) {
            $this->pay($spiky, 500);
        }

        $healthy = $this->makeMerchant();
        foreach (range(1, 6) as $i) {
            $this->pay($healthy, 500);
        }

        $big = $this->pay($healthy, 60000);

        $risk = app(RiskMonitor::class);
        $flagged = $risk->failureRates(7);

        $this->assertCount(1, $flagged);
        $this->assertSame($spiky->id, $flagged->first()->merchant_id);
        $this->assertSame(50.0, $flagged->first()->rate);
        $this->assertSame([$big->id], $risk->highValue(7)->pluck('id')->all());
    }

    public function test_small_samples_are_not_flagged(): void
    {
        $m = $this->makeMerchant();
        $this->pay($m, 500, 'failed');
        $this->pay($m, 500, 'failed');

        $this->assertCount(0, app(RiskMonitor::class)->failureRates(7));
    }

    public function test_exceptions_page_lists_flagged_merchants(): void
    {
        $m = $this->makeMerchant();
        foreach (range(1, 5) as $i) {
            $this->pay($m, 100, 'failed');
        }

        $this->actingAs($this->makeUser(User::OFFICER))->get('/officer/exceptions?days=14')
            ->assertOk()->assertSee('Test Mart')->assertSee('100%');
    }

    public function test_officer_generates_settlements_but_cannot_approve_or_pay_them(): void
    {
        $officer = $this->makeUser(User::OFFICER);
        $m = $this->makeMerchant(Merchant::APPROVED, 2.0);
        $this->pay($m, 1000);

        $this->actingAs($this->makeUser(User::STAFF))
            ->post('/staff/settlements/generate', ['until' => now()->toDateString()])->assertNotFound();

        $this->actingAs($officer)->post('/officer/settlements/generate', ['until' => now()->toDateString()])->assertSessionHasNoErrors();
        $settlement = Settlement::firstOrFail();
        $this->assertSame('980.00', (string) $settlement->net_amount);
        $this->assertSame($officer->id, $settlement->generated_by);
        $this->assertSame(Settlement::PENDING, $settlement->status);

        // Payout authority sits with accounts: the routes don't exist for the officer.
        $this->actingAs($officer)->post("/officer/settlements/{$settlement->id}/approve")->assertNotFound();
        $this->actingAs($officer)->post("/officer/settlements/{$settlement->id}/pay", ['bank_reference' => 'EFT-1'])->assertNotFound();
        $this->assertSame(Settlement::PENDING, $settlement->fresh()->status);
    }

    public function test_transactions_can_be_filtered_by_minimum_amount(): void
    {
        $m = $this->makeMerchant();
        $this->pay($m, 100, 'success', 'SMALL-REF');
        $this->pay($m, 75000, 'success', 'BIG-REF');

        $this->actingAs($this->makeUser(User::OFFICER))->get('/officer/transactions?min=50000')
            ->assertOk()->assertSee('BIG-REF')->assertDontSee('SMALL-REF');
    }

    public function test_admin_can_create_officer_accounts(): void
    {
        $this->actingAs($this->makeUser(User::ADMIN))->post('/admin/staff', [
            'name' => 'New Officer', 'email' => 'new.officer@example.test', 'role' => 'officer',
            'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
        ])->assertRedirect('/admin/staff');

        $this->assertSame(User::OFFICER, User::where('email', 'new.officer@example.test')->value('role'));
    }
}
