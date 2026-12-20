<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\FieldVisit;
use App\Models\Merchant;
use App\Models\OfficerProfile;
use App\Models\QrCode;
use App\Models\TerminalRequest;
use App\Models\User;
use App\Services\QrIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\MakesMerchants;
use Tests\TestCase;

/** The field Acquiring Officer: applications, KYC, QR issuance, visits, terminals, targets. */
class OfficerPortalTest extends TestCase
{
    use MakesMerchants, RefreshDatabase;

    private function officer(array $profile = []): User
    {
        $u = User::create(['name' => 'Mizan Hossain', 'email' => 'o'.uniqid().'@example.test', 'phone' => '01700000006', 'password' => 'password', 'role' => User::OFFICER]);
        OfficerProfile::create($profile + ['user_id' => $u->id, 'employee_id' => 'OFF-'.random_int(1000, 9999), 'branch' => 'Mirpur Branch', 'city' => 'Dhaka',
            'monthly_target' => 85, 'commission_per_approval' => 500, 'commission_per_qr' => 150]);

        return $u;
    }

    private function application(User $officer, string $name = 'Shop A', array $over = []): Merchant
    {
        $u = User::create(['name' => $name.' Owner', 'email' => strtolower(str_replace(' ', '', $name)).uniqid().'@example.test', 'phone' => '01711'.random_int(100000, 999999), 'password' => 'password', 'role' => User::MERCHANT]);

        return $u->merchant()->create($over + [
            'business_name' => $name, 'business_type' => 'Grocery & supermarkets', 'mcc' => '5411', 'phone' => $u->phone, 'address' => 'House 1, Mirpur',
            'city' => 'Dhaka', 'trade_license_no' => 'TL-1', 'nid_no' => '19901234'.random_int(100, 999), 'bank_name' => 'Sonali', 'bank_account_name' => $name,
            'bank_account_no' => '123456', 'status' => 'draft', 'channel' => 'dashboard', 'onboarded_by' => $officer->id, 'proposed_mdr' => 1.5, 'mdr_percent' => 1.5,
        ]);
    }

    private function docs(Merchant $m, int $count = 4): Merchant
    {
        $m->update(['docs_received' => array_fill_keys(array_slice(array_keys(config('bangla_qr.onboarding.documents')), 0, $count), true)]);

        return $m;
    }

    private function ready(Merchant $m): Merchant
    {
        $this->docs($m)->update(['field_verified_at' => now(), 'field_verified_by' => $m->onboarded_by, 'field_note' => 'Shop matches the licence']);

        return $m->fresh();
    }

    public function test_only_officers_reach_the_officer_panel(): void
    {
        $officer = $this->officer();

        foreach (['/officer', '/officer/merchants', '/officer/kyc', '/officer/qr', '/officer/visits', '/officer/terminals', '/officer/targets', '/officer/support', '/officer/applications/bulk', '/officer/onboarding/create'] as $url) {
            $this->actingAs($officer)->get($url)->assertOk();
        }
        foreach (['/admin', '/staff', '/risk', '/manager', '/accounts', '/merchant', '/customer'] as $url) {
            $this->actingAs($officer)->get($url)->assertForbidden();
        }
        foreach ([User::STAFF, User::RISK, User::MANAGER, User::ACCOUNTS, User::MERCHANT, User::CUSTOMER] as $role) {
            $this->actingAs($this->makeUser($role))->get('/officer')->assertForbidden();
        }
    }

    public function test_the_shell_and_dashboard_match_the_officer_design(): void
    {
        $officer = $this->officer(['employee_id' => 'OFF-1042']);

        $this->actingAs($officer)->get('/officer')->assertOk()
            ->assertSee('Acquiring Officer')->assertSee('Acquiring Officer Panel')->assertSee('My Dashboard')
            ->assertSee('Acquisition')->assertSee('New Application')->assertSee('My Merchants')->assertSee('KYC Review')->assertSee('QR Issuance')
            ->assertSee('Field')->assertSee('Visit Schedule')->assertSee('Terminal Requests')
            ->assertSee('Targets &amp; Commission', false)->assertSee('Support')
            ->assertSee('Mirpur Branch · Dhaka')->assertSee('ID OFF-1042')->assertSee('Search application, merchant, NID, phone')
            ->assertSee('Bulk upload')->assertSee('+ New merchant application')
            ->assertSee('Onboarding pipeline')->assertSee('Merchant applications')->assertSee('Quick application')->assertSee('Save &amp; continue to KYC', false)
            ->assertSee("Today's tasks", false)->assertDontSee('System online');
    }

    public function test_pipeline_stage_is_worked_out_from_documents_field_check_and_status(): void
    {
        $officer = $this->officer();
        $m = $this->application($officer);

        $this->assertSame('submitted', $m->stage());
        $this->assertSame('Pending', $m->kycLabel());

        $this->docs($m, 2);
        $this->assertSame('doc_check', $m->fresh()->stage());
        $this->assertSame('Incomplete', $m->fresh()->kycLabel());
        $this->assertSame('bank account proof', $m->fresh()->firstMissingDocument());   // NID and licence are in, so the next one is the bank proof

        $this->docs($m, 4);
        $this->assertSame('field_visit', $m->fresh()->stage());
        $this->assertSame('Verified', $m->fresh()->kycLabel());
        $this->assertNull($m->fresh()->firstMissingDocument());

        $m->update(['field_verified_at' => now()]);
        $this->assertSame('ready', $m->fresh()->stage());

        $m->update(['status' => 'pending']);
        $this->assertSame('with_manager', $m->fresh()->stage());

        $m->update(['status' => 'approved']);
        $this->assertSame('approved', $m->fresh()->stage());
        app(QrIssuer::class)->issue($m, 'static', 'Counter');
        $this->assertSame('qr_issued', $m->fresh()->stage());

        $m->update(['status' => 'rejected']);
        $this->assertSame('rejected', $m->fresh()->stage());
        $this->assertSame('Mismatch', $m->fresh()->kycLabel());
        $this->assertSame('APP-'.str_pad((string) $m->id, 5, '0', STR_PAD_LEFT), $m->applicationNo());
    }

    public function test_dashboard_kpis_pipeline_and_tasks(): void
    {
        $officer = $this->officer(['monthly_target' => 85]);

        $a = $this->application($officer, 'Shop A', ['status' => 'approved', 'reviewed_at' => now()]);
        app(QrIssuer::class)->issue($a, 'static', 'Main counter', null, null, null, null, null, null, $officer->id);
        $this->application($officer, 'Shop B', ['status' => 'approved', 'reviewed_at' => now()]);
        $c = $this->application($officer, 'Shop C', ['status' => 'pending']);
        $c->forceFill(['created_at' => now()->startOfMonth()->subDays(2)])->save();   // last month, and well past the follow-up limit
        $this->application($officer, 'Shop D');                                       // a draft this month

        $this->actingAs($officer)->get('/officer')->assertOk()
            ->assertSee('+2 vs last month')                                            // 3 this month against 1 last month
            ->assertSee('67% approval rate')                                           // 2 approved of 3 lodged
            ->assertSee('1 older than 3 days')
            ->assertSee('+1 this week')
            ->assertSee('2 of 85 approvals')
            ->assertSee('<span>Submitted</span><b>2</b>', false)->assertSee('<span>Approved</span><b>1</b>', false)->assertSee('<span>QR issued</span><b>1</b>', false)
            ->assertSee('Issue QR and deliver stand – Shop B')->assertSee('Deliver the QR stand – Shop A')
            ->assertSee('Collect missing owner NID copy – Shop C')->assertSee('Follow up 1 application older than 3 days');
    }

    public function test_todays_visit_and_ready_applications_appear_as_tasks(): void
    {
        $officer = $this->officer();
        $padma = $this->application($officer, 'Padma Pharmacy', ['address' => 'Mirpur 10']);
        FieldVisit::create(['merchant_id' => $padma->id, 'officer_id' => $officer->id, 'purpose' => 'field_verification', 'scheduled_at' => now()->setTime(11, 0), 'status' => 'scheduled']);
        $ready = $this->ready($this->application($officer, 'Ready Shop'));

        $this->actingAs($officer)->get('/officer')
            ->assertSee('Field verification 11:00 – Padma Pharmacy, Mirpur 10')->assertSee('Submit Ready Shop to the manager');
        $this->assertSame('ready', $ready->stage());
    }

    public function test_quick_application_creates_a_draft_with_a_placeholder_login(): void
    {
        $officer = $this->officer();
        $quick = fn (array $o = []) => $this->actingAs($officer)->post('/officer/applications/quick', $o + ['business_name' => 'Khulna Sweets', 'mcc' => '5812', 'phone' => '01711482482']);

        $quick()->assertSessionHasNoErrors();

        $m = Merchant::firstOrFail();
        $this->assertSame('draft', $m->status);
        $this->assertSame($officer->id, $m->onboarded_by);
        $this->assertSame('5812', $m->mcc);
        $this->assertSame('01711482482@pending.invalid', $m->user->email);
        $this->assertSame(User::MERCHANT, $m->user->role);
        $this->assertSame('Dhaka', $m->city);

        $quick()->assertSessionHasErrors('phone');                                    // same phone again
        $quick(['mcc' => '9999', 'phone' => '01811111111'])->assertSessionHasErrors('mcc');
        $quick(['phone' => 'abc'])->assertSessionHasErrors('phone');
        $this->assertSame(1, Merchant::count());
    }

    public function test_a_quick_application_needs_a_real_email_and_password_before_it_can_be_sent(): void
    {
        $officer = $this->officer();
        $this->actingAs($officer)->post('/officer/applications/quick', ['business_name' => 'Khulna Sweets', 'mcc' => '5812', 'phone' => '01711482482']);
        $m = $this->ready(Merchant::firstOrFail());
        $m->update(['trade_license_no' => 'TL-9', 'nid_no' => '1234567890', 'address' => 'Road 4', 'bank_name' => 'Sonali', 'bank_account_name' => 'Khulna Sweets', 'bank_account_no' => '555']);

        $this->actingAs($officer)->get("/officer/merchants/{$m->id}")->assertSee('has no login yet')->assertSee('Before you can submit')->assertSee('owner email');
        $this->actingAs($officer)->post("/officer/onboarding/{$m->id}/submit")->assertSessionHasErrors('submit');
        $this->assertSame('draft', $m->fresh()->status);

        $edit = fn (array $o) => $this->actingAs($officer)->put("/officer/onboarding/{$m->id}", $o + [
            'owner_name' => 'Abdul Karim', 'email' => 'karim@example.test', 'password' => 'secret-pass', 'phone' => '01711482482', 'business_name' => 'Khulna Sweets',
            'mcc' => '5812', 'trade_license_no' => 'TL-9', 'nid_no' => '1234567890', 'address' => 'Road 4', 'city' => 'Khulna', 'bank_name' => 'Sonali',
            'bank_account_name' => 'Khulna Sweets', 'bank_account_no' => '555', 'proposed_mdr' => 1.5, 'intent' => 'draft']);

        $edit(['password' => ''])->assertSessionHasErrors('password');                 // the placeholder user has no usable password yet
        $edit(['email' => 'x@pending.invalid'])->assertSessionHasErrors('email');
        $edit([])->assertSessionHasNoErrors();

        $m->refresh();
        $this->assertSame('karim@example.test', $m->user->email);
        $this->assertTrue(Hash::check('secret-pass', $m->user->password));
        $this->assertFalse($m->hasPlaceholderEmail());

        $this->actingAs($officer)->post("/officer/onboarding/{$m->id}/submit")->assertSessionHasNoErrors();
        $this->assertSame('pending', $m->fresh()->status);
    }

    public function test_documents_are_recorded_and_validated(): void
    {
        $officer = $this->officer();
        $m = $this->application($officer);

        $this->actingAs($officer)->post("/officer/merchants/{$m->id}/documents", ['docs' => ['nid', 'bank_proof']])->assertSessionHasNoErrors();
        $this->assertSame(['nid' => true, 'bank_proof' => true], $m->fresh()->docs_received);
        $this->assertSame('doc_check', $m->fresh()->stage());
        $this->assertTrue($m->events()->where('type', 'documents')->where('note', '2 of 4 documents collected')->exists());

        $this->actingAs($officer)->post("/officer/merchants/{$m->id}/documents", ['docs' => ['passport']])->assertSessionHasErrors('docs.0');
        $this->actingAs($officer)->post("/officer/merchants/{$m->id}/documents", [])->assertSessionHasNoErrors();   // un-ticking everything is allowed
        $this->assertSame([], $m->fresh()->docs_received);

        $m->update(['status' => 'approved']);
        $this->actingAs($officer)->post("/officer/merchants/{$m->id}/documents", ['docs' => ['nid']])->assertSessionHasErrors('documents');
    }

    public function test_field_verification_is_recorded_and_closes_the_scheduled_visit(): void
    {
        $officer = $this->officer();
        $m = $this->docs($this->application($officer));
        $visit = FieldVisit::create(['merchant_id' => $m->id, 'officer_id' => $officer->id, 'purpose' => 'field_verification', 'scheduled_at' => now()->addHour(), 'status' => 'scheduled']);

        $this->actingAs($officer)->post("/officer/merchants/{$m->id}/field", ['result' => 'verified'])->assertSessionHasErrors('note');
        $this->actingAs($officer)->post("/officer/merchants/{$m->id}/field", ['result' => 'issues', 'note' => 'Shop was closed'])->assertSessionHasNoErrors();
        $this->assertNull($m->fresh()->field_verified_at);
        $this->assertSame('field_visit', $m->fresh()->stage());

        $this->actingAs($officer)->post("/officer/merchants/{$m->id}/field", ['result' => 'verified', 'note' => 'Open, stock matches'])->assertSessionHasNoErrors();
        $m->refresh();
        $this->assertNotNull($m->field_verified_at);
        $this->assertSame($officer->id, $m->field_verified_by);
        $this->assertSame('ready', $m->stage());
        $this->assertSame('done', $visit->fresh()->status);
        $this->assertTrue($m->events()->where('type', 'field_check')->exists());
    }

    public function test_an_application_goes_to_the_manager_only_when_it_is_ready(): void
    {
        $officer = $this->officer();
        $m = $this->application($officer);

        $this->actingAs($officer)->get("/officer/merchants/{$m->id}")->assertOk()->assertSee('Before you can submit')->assertSee('Collect all 4 documents')->assertSee('Record the field verification');

        $this->ready($m);
        $this->actingAs($officer)->get("/officer/merchants/{$m->id}")->assertDontSee('Before you can submit');
        $this->actingAs($officer)->post("/officer/onboarding/{$m->id}/submit")->assertRedirect("/officer/merchants/{$m->id}");

        $this->assertSame('pending', $m->fresh()->status);
        $this->assertSame('with_manager', $m->fresh()->stage());
        $this->assertNotNull($m->fresh()->submitted_at);
        $this->actingAs($this->makeUser(User::MANAGER))->get('/manager/applications')->assertOk()->assertSee('Shop A');
    }

    public function test_the_manager_sending_it_back_shows_on_the_officers_page_and_dashboard(): void
    {
        $officer = $this->officer();
        $m = $this->ready($this->application($officer, 'Comilla Cloth', ['status' => 'pending']));

        $this->actingAs($this->makeUser(User::MANAGER))->post("/manager/applications/{$m->id}/decide", ['action' => 'return', 'note' => 'Account name does not match'])->assertSessionHasNoErrors();

        $this->actingAs($officer)->get("/officer/merchants/{$m->id}")->assertSee('Sent back by the onboarding manager')->assertSee('Account name does not match');
        $this->actingAs($officer)->get('/officer')->assertSee('Fix Comilla Cloth: the manager sent it back');
        $this->actingAs($officer)->get('/officer/kyc')->assertSee('Comilla Cloth');
    }

    public function test_a_rejected_application_can_be_reopened_and_resubmitted(): void
    {
        $officer = $this->officer();
        $m = $this->ready($this->application($officer, 'Sylhet Books', ['status' => 'rejected', 'review_note' => 'Mismatch', 'submitted_at' => now()]));

        $this->actingAs($officer)->get('/officer')->assertSee('Reopen');
        $this->actingAs($officer)->post("/officer/merchants/{$m->id}/reopen")->assertRedirect("/officer/merchants/{$m->id}");

        $m->refresh();
        $this->assertSame('draft', $m->status);
        $this->assertNull($m->review_note);
        $this->assertNull($m->submitted_at);
        $this->assertTrue($m->events()->where('type', 'reopened')->exists());

        $this->actingAs($officer)->post("/officer/merchants/{$m->id}/reopen")->assertSessionHasErrors('reopen');   // not rejected any more
    }

    public function test_officers_only_see_and_touch_their_own_applications(): void
    {
        $a = $this->officer();
        $b = $this->officer();
        $mine = $this->application($a, 'Alpha Store', ['nid_no' => '1111111111']);
        $theirs = $this->application($b, 'Beta Store', ['nid_no' => '2222222222']);

        $this->actingAs($a)->get('/officer/merchants')->assertSee('Alpha Store')->assertDontSee('Beta Store');
        $this->actingAs($a)->get('/officer/search?q=2222222222')->assertDontSee('Beta Store');
        $this->actingAs($a)->get('/officer/search?q=1111111111')->assertSee('Alpha Store');

        foreach (['get' => "/officer/merchants/{$theirs->id}", 'post1' => "/officer/merchants/{$theirs->id}/documents", 'post2' => "/officer/merchants/{$theirs->id}/field",
                  'post3' => "/officer/merchants/{$theirs->id}/reopen", 'post4' => "/officer/onboarding/{$theirs->id}/submit"] as $verb => $url) {
            $res = str_starts_with($verb, 'get') ? $this->actingAs($a)->get($url) : $this->actingAs($a)->post($url, ['result' => 'verified', 'note' => 'x']);
            $res->assertNotFound();
        }
        $this->actingAs($a)->get("/officer/onboarding/{$theirs->id}/edit")->assertNotFound();
        $this->actingAs($a)->get("/officer/merchants/{$mine->id}")->assertOk();
    }

    public function test_my_merchants_filters_by_stage_and_searches(): void
    {
        $officer = $this->officer();
        $this->application($officer, 'Plain Shop', ['phone' => '01711111111', 'nid_no' => '3333333333']);
        $this->docs($this->application($officer, 'Docs Shop'), 2);
        $this->application($officer, 'Done Shop', ['status' => 'rejected']);

        $this->actingAs($officer)->get('/officer/merchants')->assertSee('Plain Shop')->assertSee('Docs Shop')->assertSee('Done Shop')->assertSee('All (3)');
        $this->actingAs($officer)->get('/officer/merchants?stage=doc_check')->assertSee('Docs Shop')->assertDontSee('Plain Shop');
        $this->actingAs($officer)->get('/officer/merchants?stage=rejected')->assertSee('Done Shop')->assertDontSee('Docs Shop');

        $m = Merchant::where('business_name', 'Plain Shop')->first();
        foreach (['Plain', '01711111111', '3333333333', $m->applicationNo()] as $q) {
            $this->actingAs($officer)->get('/officer/merchants?q='.urlencode($q))->assertSee('Plain Shop')->assertDontSee('Docs Shop');
        }
    }

    public function test_kyc_review_lists_only_work_still_to_do_oldest_first(): void
    {
        $officer = $this->officer();
        $old = $this->application($officer, 'Older Shop');
        $old->forceFill(['created_at' => now()->subDays(6)])->save();
        $this->application($officer, 'Newer Shop');
        $this->application($officer, 'Approved Shop', ['status' => 'approved']);
        $this->application($officer, 'Rejected Shop', ['status' => 'rejected']);

        $this->actingAs($officer)->get('/officer/kyc')->assertOk()
            ->assertSeeInOrder(['Older Shop', 'Newer Shop'])->assertDontSee('Approved Shop')->assertDontSee('Rejected Shop')->assertSee('Missing: owner NID copy');
    }

    public function test_officers_issue_qr_codes_for_their_approved_merchants_and_track_the_stand(): void
    {
        $officer = $this->officer();
        $m = $this->application($officer, 'Fresh Mart', ['status' => 'approved']);
        $pending = $this->application($officer, 'Pending Shop', ['status' => 'pending']);
        $stranger = $this->application($this->officer(), 'Not Mine', ['status' => 'approved']);

        $this->actingAs($officer)->get('/officer/qr')->assertOk()->assertSee('Fresh Mart')->assertDontSee('Not Mine')->assertDontSee('Pending Shop');

        $this->actingAs($officer)->post("/officer/qr/issue/{$pending->id}")->assertSessionHasErrors('qr');
        $this->actingAs($officer)->post("/officer/qr/issue/{$stranger->id}")->assertNotFound();
        $this->actingAs($officer)->post("/officer/qr/issue/{$m->id}")->assertSessionHasNoErrors();

        $qr = QrCode::firstOrFail();
        $this->assertSame('static', $qr->type);
        $this->assertSame($officer->id, $qr->issued_by);
        $this->assertNull($qr->delivered_at);
        $this->assertTrue(AuditLog::where('action', 'qr.issued')->exists());
        $this->assertSame('qr_issued', $m->fresh()->stage());

        $this->actingAs($officer)->get("/officer/qr/{$qr->id}")->assertOk()->assertSee($qr->displayId())->assertSee('<svg', false)->assertSee('Mark stand delivered');
        $this->actingAs($officer)->get("/officer/qr/{$qr->id}?print=1")->assertSee("addEventListener('load'", false);
        $svg = $this->actingAs($officer)->get("/officer/qr/{$qr->id}/download")->assertOk();
        $this->assertStringContainsString('image/svg+xml', $svg->headers->get('Content-Type'));
        $this->actingAs($officer)->get('/officer')->assertSee('Deliver the QR stand – Fresh Mart');

        $this->actingAs($officer)->patch("/officer/qr/{$qr->id}/deliver");
        $this->assertNotNull($qr->fresh()->delivered_at);
        $this->actingAs($officer)->get('/officer')->assertDontSee('Deliver the QR stand – Fresh Mart');

        $other = $this->officer();
        $this->actingAs($other)->get("/officer/qr/{$qr->id}")->assertNotFound();
        $this->actingAs($other)->get("/officer/qr/{$qr->id}/download")->assertNotFound();
        $this->actingAs($other)->patch("/officer/qr/{$qr->id}/deliver")->assertNotFound();
    }

    public function test_visits_can_be_scheduled_completed_and_cancelled(): void
    {
        $officer = $this->officer();
        $m = $this->docs($this->application($officer, 'Visit Shop'));
        $stranger = $this->application($this->officer(), 'Not Mine');
        $book = fn (array $o = []) => $this->actingAs($officer)->post('/officer/visits', $o + ['merchant_id' => $m->id, 'purpose' => 'field_verification', 'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i')]);

        $this->actingAs($officer)->get('/officer/visits?merchant='.$m->id)->assertOk()->assertSee('Visit Shop');
        $book()->assertSessionHasNoErrors();
        $book(['merchant_id' => $stranger->id])->assertSessionHasErrors('merchant_id');
        $book(['scheduled_at' => now()->subDays(2)->format('Y-m-d\TH:i')])->assertSessionHasErrors('scheduled_at');
        $book(['purpose' => 'party'])->assertSessionHasErrors('purpose');
        $this->assertSame(1, FieldVisit::count());

        $v = FieldVisit::first();
        $this->actingAs($officer)->post("/officer/visits/{$v->id}/complete", ['result' => 'ok'])->assertSessionHasErrors('outcome');
        $this->actingAs($officer)->post("/officer/visits/{$v->id}/complete", ['result' => 'ok', 'outcome' => 'Everything matches'])->assertSessionHasNoErrors();

        $v->refresh();
        $this->assertSame('done', $v->status);
        $this->assertNotNull($m->fresh()->field_verified_at, 'a clean field-verification visit verifies the application');
        $this->actingAs($officer)->post("/officer/visits/{$v->id}/complete", ['result' => 'ok', 'outcome' => 'again'])->assertSessionHasErrors('visit');

        $book(['scheduled_at' => now()->addDays(2)->format('Y-m-d\TH:i')]);
        $v2 = FieldVisit::latest('id')->first();
        $this->actingAs($officer)->post("/officer/visits/{$v2->id}/complete", ['result' => 'issues', 'outcome' => 'Shop was closed']);
        $this->assertNull($m->fresh()->field_verified_at, 'an unclean result clears the verification');
        $this->assertSame('Shop was closed', $m->fresh()->field_note);

        $book(['purpose' => 'training']);
        $v3 = FieldVisit::latest('id')->first();
        $this->actingAs($officer)->post("/officer/visits/{$v3->id}/cancel");
        $this->assertSame('cancelled', $v3->fresh()->status);

        $this->actingAs($this->officer())->post("/officer/visits/{$v3->id}/cancel")->assertNotFound();
        $this->actingAs($officer)->get('/officer/visits')->assertSee('Everything matches');
    }

    public function test_terminal_requests_flow_from_the_officer_to_operations(): void
    {
        $officer = $this->officer();
        $m = $this->application($officer, 'Fresh Mart', ['status' => 'approved']);
        $pending = $this->application($officer, 'Pending Shop', ['status' => 'pending']);
        $ask = fn (array $o = []) => $this->actingAs($officer)->post('/officer/terminals', $o + ['merchant_id' => $m->id, 'type' => 'qr_stand', 'quantity' => 2, 'notes' => 'One per counter']);

        $ask(['merchant_id' => $pending->id])->assertSessionHasErrors('merchant_id');
        $ask(['quantity' => 99])->assertSessionHasErrors('quantity');
        $ask(['type' => 'drone'])->assertSessionHasErrors('type');
        $ask()->assertSessionHasNoErrors();

        $r = TerminalRequest::firstOrFail();
        $this->assertStringStartsWith('TRM-', $r->reference);
        $this->assertSame('requested', $r->status);
        $this->actingAs($officer)->get('/officer/terminals')->assertSee($r->reference)->assertSee('2 × QR stand');

        $staff = $this->makeUser(User::STAFF);
        $this->actingAs($staff)->get('/staff/terminals')->assertOk()->assertSee($r->reference)->assertSee('Fresh Mart');
        $this->actingAs($this->makeUser(User::ADMIN))->get('/admin/terminals')->assertOk();

        $set = fn (string $status, string $note = '') => $this->actingAs($staff)->post("/staff/terminals/{$r->id}", ['status' => $status, 'note' => $note]);
        $set('delivered')->assertSessionHasErrors('status');             // cannot skip steps
        $set('rejected')->assertSessionHasErrors('note');               // a rejection needs a reason
        $set('approved')->assertSessionHasNoErrors();
        $set('dispatched', 'Courier tomorrow')->assertSessionHasNoErrors();
        $set('delivered')->assertSessionHasNoErrors();
        $set('approved')->assertSessionHasErrors('status');             // closed

        $r->refresh();
        $this->assertSame('delivered', $r->status);
        $this->assertSame($staff->id, $r->handled_by);
        $this->actingAs($officer)->get('/officer/terminals')->assertSee('Courier tomorrow');

        $this->actingAs($this->makeUser(User::RISK))->get('/risk/terminals')->assertNotFound();
    }

    public function test_targets_and_commission(): void
    {
        $officer = $this->officer(['monthly_target' => 10, 'commission_per_approval' => 500, 'commission_per_qr' => 150]);
        $a = $this->application($officer, 'Shop A', ['status' => 'approved', 'reviewed_at' => now()]);
        $this->application($officer, 'Shop B', ['status' => 'approved', 'reviewed_at' => now()]);
        app(QrIssuer::class)->issue($a, 'static', 'Counter', null, null, null, null, null, null, $officer->id);

        $this->actingAs($officer)->get('/officer/targets')->assertOk()
            ->assertSee('Targets &amp; commission', false)->assertSee('2 of 10 approvals')->assertSee('20%')
            ->assertSee('৳1,150.00')                                           // 2 x 500 + 1 x 150
            ->assertSee('Last six months')->assertSee(now()->format('F Y'))->assertSee('payroll is handled separately');
    }

    public function test_an_officer_with_no_target_set_sees_that_plainly(): void
    {
        $officer = $this->officer(['monthly_target' => 0]);

        $this->actingAs($officer)->get('/officer')->assertSee('No target set');
    }

    public function test_bulk_upload_creates_drafts_and_shows_passwords_once(): void
    {
        $officer = $this->officer();
        $this->application($officer, 'Existing', [])->user->update(['email' => 'taken@example.test']);

        $csv = implode("\n", [
            'business_name,mcc,owner_name,phone,email,address,city',
            'Khulna Sweets,5812,Abdul Karim,01711000001,karim@example.test,Road 4,Khulna',
            'Rajshahi Silk,5651,Rina Begum,01711000002,rina@example.test,,',
            'Bad Category,9999,Someone,01711000003,bad@example.test,,',
            'Dup Email,5411,Dup Owner,01711000004,taken@example.test,,',
            'No Email,5411,No Mail,01711000005,not-an-email,,',
        ]);

        $this->actingAs($officer)->post('/officer/applications/bulk', ['file' => UploadedFile::fake()->createWithContent('apps.csv', $csv)])->assertRedirect('/officer/applications/bulk');

        $result = session('bulk_result');
        $this->assertCount(2, $result['created']);
        $this->assertCount(3, $result['skipped']);
        $this->assertSame(['Khulna Sweets', 'Rajshahi Silk'], array_column($result['created'], 'name'));

        $khulna = Merchant::where('business_name', 'Khulna Sweets')->firstOrFail();
        $this->assertSame('draft', $khulna->status);
        $this->assertSame($officer->id, $khulna->onboarded_by);
        $this->assertSame('Khulna', $khulna->city);
        $this->assertSame('Dhaka', Merchant::where('business_name', 'Rajshahi Silk')->first()->city, 'a blank city falls back to the officer city');
        $this->assertTrue(Hash::check($result['created'][0]['password'], $khulna->user->password));
        $this->assertNull(Merchant::where('business_name', 'Bad Category')->first());

        $this->actingAs($officer)->get('/officer/applications/bulk')->assertOk()->assertSee('2 created, 3 skipped')->assertSee($result['created'][0]['password'])->assertSee('Copy these passwords now');
        $this->actingAs($officer)->get('/officer/applications/bulk')->assertDontSee($result['created'][0]['password']);
    }

    public function test_bulk_upload_rejects_a_file_without_the_right_columns_and_offers_a_template(): void
    {
        $officer = $this->officer();

        $this->actingAs($officer)->post('/officer/applications/bulk', ['file' => UploadedFile::fake()->createWithContent('bad.csv', "name,phone\nA,1\n")])->assertSessionHasErrors('file');
        $this->assertSame(1, 1 + Merchant::count());

        $tpl = $this->actingAs($officer)->get('/officer/applications/bulk/template')->assertOk()->streamedContent();
        $this->assertStringContainsString('business_name,mcc,owner_name,phone,email', $tpl);
    }

    public function test_admin_sets_officer_targets_and_creates_officer_accounts(): void
    {
        $admin = $this->makeUser(User::ADMIN);

        $this->actingAs($admin)->post('/admin/staff', ['name' => 'New Officer', 'email' => 'new.acq@example.test', 'role' => 'officer', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass'])
            ->assertRedirect('/admin/staff');
        $officer = User::where('email', 'new.acq@example.test')->firstOrFail();
        $this->assertSame(User::OFFICER, $officer->role);

        $this->actingAs($admin)->get('/admin/staff')->assertSee('Acquiring officer')->assertSee('Officer profile');
        $this->actingAs($officer)->get('/officer')->assertOk()->assertSee('ID OFF-'.str_pad((string) $officer->id, 4, '0', STR_PAD_LEFT))->assertSee('No target set');

        $fields = ['employee_id' => 'OFF-7001', 'branch' => 'Gulshan Branch', 'city' => 'Dhaka', 'monthly_target' => 60, 'commission_per_approval' => 400, 'commission_per_qr' => 100];
        $this->actingAs($admin)->put("/admin/staff/{$officer->id}/officer", $fields)->assertSessionHasNoErrors();

        $p = $officer->officerProfile->fresh();
        $this->assertSame(['OFF-7001', 'Gulshan Branch', 60], [$p->employee_id, $p->branch, $p->monthly_target]);
        $this->actingAs($officer)->get('/officer')->assertSee('Gulshan Branch · Dhaka')->assertSee('ID OFF-7001');

        $other = $this->officer(['employee_id' => 'OFF-7002']);
        $this->actingAs($admin)->put("/admin/staff/{$other->id}/officer", $fields)->assertSessionHasErrors('employee_id');   // employee ids are unique
        $this->actingAs($admin)->put('/admin/staff/'.$this->makeUser(User::STAFF)->id.'/officer', $fields)->assertNotFound();
        $this->actingAs($this->makeUser(User::STAFF))->put("/admin/staff/{$officer->id}/officer", $fields)->assertForbidden();
    }

    public function test_the_risk_role_now_has_its_own_panel_and_menu_label(): void
    {
        $this->actingAs($this->makeUser(User::RISK))->get('/risk')->assertOk()->assertSee('Risk');
        $this->actingAs($this->makeUser(User::ADMIN))->get('/admin/staff/create')->assertOk()->assertSee('Risk officer')->assertSee('Acquiring officer');
    }
}
