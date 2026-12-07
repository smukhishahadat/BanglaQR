<?php

namespace Tests\Feature;

use App\Models\Merchant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesMerchants;
use Tests\TestCase;

class ManagerPanelTest extends TestCase
{
    use MakesMerchants, RefreshDatabase;

    private function allChecks(): array
    {
        return ['checks' => array_keys(config('bangla_qr.onboarding.kyc'))];
    }

    public function test_only_managers_reach_the_manager_panel(): void
    {
        $manager = $this->makeUser(User::MANAGER);

        $this->actingAs($manager)->get('/manager')->assertOk();
        $this->actingAs($manager)->get('/manager/applications')->assertOk();
        $this->actingAs($manager)->get('/admin')->assertForbidden();
        $this->actingAs($this->makeUser(User::STAFF))->get('/manager')->assertForbidden();
        $this->actingAs($this->makeMerchant()->user)->get('/manager/applications')->assertForbidden();
    }

    public function test_login_lands_on_the_manager_dashboard(): void
    {
        $this->makeUser(User::MANAGER, 'mgr@example.test');

        $this->post('/login', ['email' => 'mgr@example.test', 'password' => 'password'])->assertRedirect('/manager');
    }

    public function test_cannot_approve_until_kyc_is_complete(): void
    {
        $manager = $this->makeUser(User::MANAGER);
        $m = $this->makeMerchant(Merchant::PENDING);

        $this->actingAs($manager)->post("/manager/applications/{$m->id}/decide", ['action' => 'approve', 'mdr_percent' => 1.2])
            ->assertSessionHasErrors('action');
        $this->assertSame(Merchant::PENDING, $m->fresh()->status);

        $this->actingAs($manager)->post("/manager/applications/{$m->id}/kyc", $this->allChecks());
        $this->assertTrue($m->fresh()->kycComplete());

        $this->actingAs($manager)->post("/manager/applications/{$m->id}/decide", ['action' => 'approve', 'mdr_percent' => 1.2])
            ->assertSessionHasNoErrors();

        $m->refresh();
        $this->assertSame(Merchant::APPROVED, $m->status);
        $this->assertSame('1.20', (string) $m->mdr_percent);
        $this->assertSame($manager->id, $m->reviewed_by);
        $this->assertSame('approved', $m->events()->first()->type);
    }

    public function test_mdr_must_stay_inside_the_managers_range(): void
    {
        $m = $this->makeMerchant(Merchant::PENDING);
        $m->update(['kyc_checks' => array_fill_keys(array_keys(config('bangla_qr.onboarding.kyc')), true)]);

        $this->actingAs($this->makeUser(User::MANAGER))
            ->post("/manager/applications/{$m->id}/decide", ['action' => 'approve', 'mdr_percent' => 9])
            ->assertSessionHasErrors('mdr_percent');
    }

    public function test_reject_and_request_info_need_a_message(): void
    {
        $manager = $this->makeUser(User::MANAGER);
        $m = $this->makeMerchant(Merchant::PENDING);

        foreach (['reject', 'request_info'] as $action) {
            $this->actingAs($manager)->post("/manager/applications/{$m->id}/decide", ['action' => $action])->assertSessionHasErrors('note');
        }

        $this->actingAs($manager)->post("/manager/applications/{$m->id}/decide", ['action' => 'reject', 'note' => 'Licence expired'])
            ->assertSessionHasNoErrors();
        $this->assertSame(Merchant::REJECTED, $m->fresh()->status);

        // Decided applications cannot be decided again.
        $this->actingAs($manager)->post("/manager/applications/{$m->id}/decide", ['action' => 'reject', 'note' => 'again'])
            ->assertSessionHasErrors('action');
    }

    public function test_info_request_round_trip_with_the_merchant(): void
    {
        $manager = $this->makeUser(User::MANAGER);
        $m = $this->makeMerchant(Merchant::PENDING);

        $this->actingAs($manager)->post("/manager/applications/{$m->id}/decide", ['action' => 'request_info', 'note' => 'Fix your NID number'])
            ->assertSessionHasNoErrors();
        $this->assertSame(Merchant::INFO_REQUESTED, $m->fresh()->status);

        $this->actingAs($m->user)->get('/customer')->assertOk()->assertSee('Fix your NID number');

        $this->actingAs($m->user)->put('/customer/profile', [
            'name' => 'Owner', 'phone' => '01711111111', 'business_name' => 'Test Mart', 'mcc' => '5411', 'city' => 'Dhaka', 'nid_no' => '1234567890',
        ])->assertSessionHasNoErrors();

        $this->assertSame(Merchant::PENDING, $m->fresh()->status);
    }

    public function test_assignment_is_limited_to_active_staff(): void
    {
        $manager = $this->makeUser(User::MANAGER);
        $staff = $this->makeUser(User::STAFF);
        $inactive = $this->makeUser(User::STAFF);
        $inactive->update(['is_active' => false]);
        $a = $this->makeMerchant(Merchant::PENDING);
        $b = $this->makeMerchant(Merchant::PENDING);

        $this->actingAs($manager)->post('/manager/applications/assign', ['ids' => [$a->id, $b->id], 'staff_id' => $staff->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($staff->id, $a->fresh()->assigned_to);
        $this->assertSame($staff->id, $b->fresh()->assigned_to);

        $this->actingAs($manager)->post("/manager/applications/{$a->id}/assign", ['staff_id' => $inactive->id])
            ->assertSessionHasErrors('staff_id');
        $this->actingAs($manager)->post("/manager/applications/{$a->id}/assign", ['staff_id' => $manager->id])
            ->assertSessionHasErrors('staff_id');

        $this->actingAs($manager)->post("/manager/applications/{$a->id}/assign", ['staff_id' => null]);
        $this->assertNull($a->fresh()->assigned_to);
    }

    public function test_admin_can_create_manager_accounts(): void
    {
        $this->actingAs($this->makeUser(User::ADMIN))->post('/admin/staff', [
            'name' => 'New Mgr', 'email' => 'newmgr@example.test', 'role' => 'manager',
            'password' => 'password1', 'password_confirmation' => 'password1',
        ])->assertRedirect('/admin/staff');

        $this->assertSame(User::MANAGER, User::where('email', 'newmgr@example.test')->value('role'));
    }
}
