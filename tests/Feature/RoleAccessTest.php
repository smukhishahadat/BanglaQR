<?php

namespace Tests\Feature;

use App\Models\QrCode;
use App\Models\User;
use App\Services\BanglaQrGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesMerchants;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use MakesMerchants, RefreshDatabase;

    public function test_guests_are_sent_to_login(): void
    {
        foreach (['/admin', '/staff', '/customer'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_each_role_reaches_only_its_own_panel(): void
    {
        $admin = $this->makeUser(User::ADMIN);
        $staff = $this->makeUser(User::STAFF);
        $customer = $this->makeMerchant()->user;

        $this->actingAs($admin)->get('/admin')->assertOk();
        $this->actingAs($admin)->get('/admin/staff')->assertOk();
        $this->actingAs($admin)->get('/staff')->assertForbidden();

        $this->actingAs($staff)->get('/staff')->assertOk();
        $this->actingAs($staff)->get('/staff/merchants')->assertOk();
        $this->actingAs($staff)->get('/admin')->assertForbidden();
        $this->actingAs($staff)->get('/admin/staff')->assertForbidden();

        $this->actingAs($customer)->get('/customer')->assertOk();
        $this->actingAs($customer)->get('/admin')->assertForbidden();
        $this->actingAs($customer)->get('/staff/merchants')->assertForbidden();
    }

    public function test_login_redirects_to_the_role_dashboard(): void
    {
        $this->makeUser(User::STAFF, 'ops@example.test');

        $this->post('/login', ['email' => 'ops@example.test', 'password' => 'password'])
            ->assertRedirect('/staff');
    }

    public function test_inactive_accounts_cannot_sign_in(): void
    {
        $u = $this->makeUser(User::STAFF, 'off@example.test');
        $u->update(['is_active' => false]);

        $this->post('/login', ['email' => 'off@example.test', 'password' => 'password'])
            ->assertSessionHasErrors('email');
    }

    public function test_customer_cannot_open_another_merchants_qr(): void
    {
        $mine = $this->makeMerchant();
        $other = $this->makeMerchant();
        $qr = $other->qrCodes()->create([
            'type' => 'static', 'label' => 'Theirs', 'status' => 'active',
            'payload' => (new BanglaQrGenerator())->build($other),
        ]);

        $this->actingAs($mine->user)->get('/customer/qr/'.$qr->id)->assertNotFound();
    }

    public function test_customer_can_issue_and_view_qr_codes_once_approved(): void
    {
        $merchant = $this->makeMerchant();

        $this->actingAs($merchant->user)
            ->post('/customer/qr', ['type' => 'dynamic', 'label' => 'Bill 1', 'amount' => 300, 'expires_in' => 30])
            ->assertRedirect();

        $qr = QrCode::firstOrFail();
        $this->assertSame('300.00', (string) $qr->amount);
        $this->actingAs($merchant->user)->get('/customer/qr/'.$qr->id)->assertOk()->assertSee('<svg', false);
    }

    public function test_pending_merchants_cannot_issue_qr_codes(): void
    {
        $merchant = $this->makeMerchant('pending');

        $this->actingAs($merchant->user)
            ->post('/customer/qr', ['type' => 'static', 'label' => 'Early'])
            ->assertSessionHasErrors('qr');

        $this->assertSame(0, QrCode::count());
    }
}
