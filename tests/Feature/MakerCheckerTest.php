<?php

namespace Tests\Feature;

use App\Models\Merchant;
use App\Models\QrCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesMerchants;
use Tests\TestCase;

class MakerCheckerTest extends TestCase
{
    use MakesMerchants, RefreshDatabase;

    private function payload(array $over = []): array
    {
        return $over + [
            'owner_name' => 'Owner One', 'email' => 'owner'.uniqid().'@example.test', 'password' => 'secret-pass',
            'phone' => '01711111111', 'business_name' => 'Corner Shop', 'mcc' => '5411', 'trade_license_no' => 'TL-1',
            'nid_no' => '1990123456', 'address' => 'House 1', 'city' => 'Dhaka', 'bank_name' => 'Sonali Bank',
            'bank_branch' => 'Main', 'bank_account_name' => 'Corner Shop', 'bank_account_no' => '1234567890',
            'proposed_mdr' => 1.2, 'intent' => 'submit',
        ];
    }

    private function onboard(User $maker, array $over = []): Merchant
    {
        $this->actingAs($maker)->post("/{$maker->role}/onboarding", $this->payload($over));

        return Merchant::latest('id')->firstOrFail();
    }

    private function decide(User $manager, Merchant $m, array $data)
    {
        return $this->actingAs($manager)->post("/manager/applications/{$m->id}/decide", $data);
    }

    private function verifyKyc(Merchant $m): void
    {
        $m->update(['kyc_checks' => array_fill_keys(array_keys(config('bangla_qr.onboarding.kyc')), true)]);
    }

    public function test_maker_submits_a_complete_application_to_the_manager(): void
    {
        $staff = $this->makeUser(User::STAFF);
        $m = $this->onboard($staff);

        $this->assertSame(Merchant::PENDING, $m->status);
        $this->assertSame('dashboard', $m->channel);
        $this->assertSame($staff->id, $m->onboarded_by);
        $this->assertNotNull($m->submitted_at);
        $this->assertSame(User::CUSTOMER, $m->user->role);
        $this->assertSame(['onboarded', 'submitted'], $m->events()->pluck('type')->sort()->values()->all());

        $this->actingAs($this->makeUser(User::MANAGER))->get('/manager/applications')->assertOk()->assertSee('Corner Shop');
    }

    public function test_drafts_need_only_the_basics_and_stay_hidden_from_the_manager(): void
    {
        $staff = $this->makeUser(User::STAFF);
        $m = $this->onboard($staff, ['intent' => 'draft', 'bank_name' => '', 'bank_account_no' => '', 'trade_license_no' => '']);

        $this->assertSame(Merchant::DRAFT, $m->status);
        $this->assertNull($m->submitted_at);

        $this->actingAs($this->makeUser(User::MANAGER))->get('/manager/applications?status=all')->assertOk()->assertDontSee('Corner Shop');

        $this->actingAs($staff)->post("/staff/onboarding/{$m->id}/submit")->assertSessionHasErrors('submit');
        $this->assertSame(Merchant::DRAFT, $m->fresh()->status);
    }

    public function test_submitting_with_missing_fields_fails_validation(): void
    {
        $this->actingAs($this->makeUser(User::STAFF))
            ->post('/staff/onboarding', $this->payload(['bank_name' => '']))
            ->assertSessionHasErrors('bank_name');

        $this->assertSame(0, Merchant::count());
    }

    public function test_manager_approves_and_the_merchant_goes_live(): void
    {
        $manager = $this->makeUser(User::MANAGER);
        $m = $this->onboard($this->makeUser(User::STAFF));

        $this->decide($manager, $m, ['action' => 'approve', 'mdr_percent' => 1.4])->assertSessionHasErrors('action'); // KYC first
        $this->verifyKyc($m);
        $this->decide($manager, $m, ['action' => 'approve', 'mdr_percent' => 1.4, 'note' => 'All verified'])->assertSessionHasNoErrors();

        $m->refresh();
        $this->assertSame(Merchant::APPROVED, $m->status);
        $this->assertSame('1.40', (string) $m->mdr_percent);
        $this->assertSame($manager->id, $m->reviewed_by);

        $this->actingAs($m->user)->post('/customer/qr', ['type' => 'static', 'label' => 'Counter'])->assertSessionHasNoErrors();
        $this->assertSame(1, QrCode::count());
    }

    public function test_manager_sends_back_and_the_maker_corrects_and_resubmits(): void
    {
        $staff = $this->makeUser(User::STAFF);
        $manager = $this->makeUser(User::MANAGER);
        $m = $this->onboard($staff);

        $this->decide($manager, $m, ['action' => 'return'])->assertSessionHasErrors('note');
        $this->decide($manager, $m, ['action' => 'return', 'note' => 'Licence number is illegible'])->assertSessionHasNoErrors();

        $m->refresh();
        $this->assertSame(Merchant::RETURNED, $m->status);
        $this->assertSame('Licence number is illegible', $m->review_note);

        // The manager cannot decide it while it is with the maker.
        $this->verifyKyc($m);
        $this->decide($manager, $m, ['action' => 'approve', 'mdr_percent' => 1.2])->assertSessionHasErrors('action');
        $this->assertSame(Merchant::RETURNED, $m->fresh()->status);

        // The maker sees the message and can edit.
        $this->actingAs($staff)->get("/staff/onboarding/{$m->id}/edit")->assertOk()->assertSee('Licence number is illegible');

        $this->actingAs($staff)->put("/staff/onboarding/{$m->id}", $this->payload([
            'email' => $m->user->email, 'trade_license_no' => 'TL-FIXED', 'business_name' => 'Corner Shop Ltd',
        ]))->assertSessionHasNoErrors();

        $m->refresh();
        $this->assertSame(Merchant::PENDING, $m->status);
        $this->assertSame('TL-FIXED', $m->trade_license_no);
        $this->assertNull($m->kyc_checks, 'KYC restarts after resubmission');
        $this->assertContains('returned', $m->events()->pluck('type')->all());
        $this->assertContains('resubmitted', $m->events()->pluck('type')->all());

        // Back in the manager's queue, decidable again.
        $this->verifyKyc($m);
        $this->decide($manager, $m, ['action' => 'approve', 'mdr_percent' => 1.2])->assertSessionHasNoErrors();
        $this->assertSame(Merchant::APPROVED, $m->fresh()->status);
    }

    public function test_manager_can_reject_and_the_maker_cannot_reopen_it(): void
    {
        $staff = $this->makeUser(User::STAFF);
        $manager = $this->makeUser(User::MANAGER);
        $m = $this->onboard($staff);

        $this->decide($manager, $m, ['action' => 'reject'])->assertSessionHasErrors('note');
        $this->decide($manager, $m, ['action' => 'reject', 'note' => 'Fraudulent licence'])->assertSessionHasNoErrors();
        $this->assertSame(Merchant::REJECTED, $m->fresh()->status);

        $this->actingAs($staff)->put("/staff/onboarding/{$m->id}", $this->payload(['email' => $m->user->email]))->assertSessionHasErrors('edit');
        $this->actingAs($staff)->get("/staff/onboarding/{$m->id}/edit")->assertRedirect();
        $this->assertSame(Merchant::REJECTED, $m->fresh()->status);
    }

    public function test_back_office_cannot_bypass_the_manager(): void
    {
        $m = $this->onboard($this->makeUser(User::STAFF));

        foreach (['/staff' => User::STAFF, '/admin' => User::ADMIN] as $prefix => $role) {
            $this->actingAs($this->makeUser($role))->post("{$prefix}/merchants/{$m->id}/review", ['action' => 'approve'])->assertSessionHasErrors('action');
            $this->actingAs($this->makeUser($role))->post("{$prefix}/merchants/{$m->id}/review", ['action' => 'reject', 'note' => 'x'])->assertSessionHasErrors('action');
        }

        $this->assertSame(Merchant::PENDING, $m->fresh()->status);
    }

    public function test_send_back_and_request_info_are_routed_by_how_the_merchant_arrived(): void
    {
        $manager = $this->makeUser(User::MANAGER);
        $selfRegistered = $this->makeMerchant(Merchant::PENDING);
        $viaDashboard = $this->onboard($this->makeUser(User::STAFF));

        $this->decide($manager, $selfRegistered, ['action' => 'return', 'note' => 'x'])->assertSessionHasErrors('action');
        $this->decide($manager, $viaDashboard, ['action' => 'request_info', 'note' => 'x'])->assertSessionHasErrors('action');
        $this->decide($manager, $selfRegistered, ['action' => 'request_info', 'note' => 'Need licence'])->assertSessionHasNoErrors();
    }

    public function test_staff_only_see_their_own_onboardings_but_admin_sees_all(): void
    {
        $a = $this->makeUser(User::STAFF);
        $b = $this->makeUser(User::STAFF);
        $m = $this->onboard($a);

        $this->actingAs($b)->get("/staff/onboarding/{$m->id}")->assertNotFound();
        $this->actingAs($b)->get('/staff/onboarding')->assertDontSee('Corner Shop');
        $this->actingAs($a)->get("/staff/onboarding/{$m->id}")->assertOk();
        $this->actingAs($this->makeUser(User::ADMIN))->get("/admin/onboarding/{$m->id}")->assertOk();
    }

    public function test_only_admin_and_staff_can_onboard(): void
    {
        foreach ([User::MANAGER, User::OFFICER, User::CUSTOMER] as $role) {
            $this->actingAs($this->makeUser($role))->get('/staff/onboarding/create')->assertForbidden();
        }
        $this->actingAs($this->makeUser(User::STAFF))->get('/staff/onboarding/create')->assertOk();
        $this->actingAs($this->makeUser(User::ADMIN))->get('/admin/onboarding/create')->assertOk();
    }

    public function test_a_submitted_application_cannot_be_edited_by_the_maker(): void
    {
        $staff = $this->makeUser(User::STAFF);
        $m = $this->onboard($staff);

        $this->actingAs($staff)->put("/staff/onboarding/{$m->id}", $this->payload(['email' => $m->user->email, 'business_name' => 'Changed']))->assertSessionHasErrors('edit');
        $this->assertSame('Corner Shop', $m->fresh()->business_name);
    }

    public function test_only_drafts_can_be_deleted(): void
    {
        $staff = $this->makeUser(User::STAFF);
        $draft = $this->onboard($staff, ['intent' => 'draft']);
        $submitted = $this->onboard($staff, ['business_name' => 'Second Shop']);

        $this->actingAs($staff)->delete("/staff/onboarding/{$submitted->id}")->assertSessionHasErrors('edit');
        $this->assertNotNull(Merchant::find($submitted->id));

        $userId = $draft->user_id;
        $this->actingAs($staff)->delete("/staff/onboarding/{$draft->id}")->assertRedirect('/staff/onboarding');
        $this->assertNull(Merchant::find($draft->id));
        $this->assertNull(User::find($userId));
    }

    public function test_sla_clock_starts_at_submission_and_pauses_while_returned(): void
    {
        $m = $this->onboard($this->makeUser(User::STAFF));
        $m->forceFill(['created_at' => now()->subDays(5)])->save();
        $this->assertFalse($m->fresh()->isOverdue(), 'created long ago, but only just submitted');

        $m->forceFill(['submitted_at' => now()->subDays(3)])->save();
        $this->assertTrue($m->fresh()->isOverdue());

        $m->update(['status' => Merchant::RETURNED]);
        $this->assertFalse($m->fresh()->isOverdue(), 'waiting on the maker');
    }
}
