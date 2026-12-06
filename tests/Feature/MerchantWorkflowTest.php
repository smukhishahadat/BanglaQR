<?php

namespace Tests\Feature;

use App\Models\Merchant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesMerchants;
use Tests\TestCase;

class MerchantWorkflowTest extends TestCase
{
    use MakesMerchants, RefreshDatabase;

    public function test_registration_creates_a_pending_merchant_and_signs_in(): void
    {
        $this->post('/register', [
            'name' => 'Owner', 'email' => 'owner@example.test', 'phone' => '01711111111',
            'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
            'business_name' => 'New Shop', 'mcc' => '5411', 'city' => 'Dhaka',
            'bank_name' => 'BRAC Bank', 'bank_branch' => 'Dhanmondi',
            'bank_account_name' => 'New Shop', 'bank_account_no' => '1234567890',
        ])->assertRedirect('/customer');

        $this->assertAuthenticated();
        $this->assertSame(Merchant::PENDING, Merchant::firstOrFail()->status);
        $this->assertSame(User::CUSTOMER, User::firstOrFail()->role);
        $this->assertSame('BRAC Bank', Merchant::firstOrFail()->bank_name);
        $this->assertSame('1234567890', Merchant::firstOrFail()->bank_account_no);
    }

    public function test_staff_can_approve_but_not_suspend(): void
    {
        $staff = $this->makeUser(User::STAFF);
        $pending = $this->makeMerchant(Merchant::PENDING);

        $this->actingAs($staff)->post("/staff/merchants/{$pending->id}/review", ['action' => 'approve'])->assertRedirect();
        $this->assertSame(Merchant::APPROVED, $pending->fresh()->status);

        $this->actingAs($staff)->post("/staff/merchants/{$pending->id}/review", ['action' => 'suspend', 'note' => 'x'])->assertForbidden();
    }

    public function test_reject_and_suspend_need_a_reason(): void
    {
        $admin = $this->makeUser(User::ADMIN);
        $merchant = $this->makeMerchant(Merchant::APPROVED);

        $this->actingAs($admin)->post("/admin/merchants/{$merchant->id}/review", ['action' => 'suspend'])
            ->assertSessionHasErrors('note');

        $this->actingAs($admin)->post("/admin/merchants/{$merchant->id}/review", ['action' => 'suspend', 'note' => 'Fraud review'])
            ->assertSessionHasNoErrors();
        $this->assertSame(Merchant::SUSPENDED, $merchant->fresh()->status);
    }

    public function test_only_admin_can_change_mdr(): void
    {
        $merchant = $this->makeMerchant();

        $this->actingAs($this->makeUser(User::STAFF))->patch("/admin/merchants/{$merchant->id}/mdr", ['mdr_percent' => 1])->assertForbidden();
        $this->actingAs($this->makeUser(User::ADMIN))->patch("/admin/merchants/{$merchant->id}/mdr", ['mdr_percent' => 0.9])->assertRedirect();

        $this->assertSame('0.90', (string) $merchant->fresh()->mdr_percent);
    }
}
