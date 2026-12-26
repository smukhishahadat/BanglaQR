<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\Dispute;
use App\Models\Merchant;
use App\Models\OfficerProfile;
use App\Models\Refund;
use App\Models\Settlement;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Analytics;
use App\Services\PaymentService;
use App\Services\QrIssuer;
use App\Services\RefundService;
use App\Support\Charts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\MakesMerchants;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use MakesMerchants, RefreshDatabase;

    private function shop(string $name = 'Alpha Mart', string $mcc = '5411', string $city = 'Dhaka', string $status = 'approved'): Merchant
    {
        $m = $this->makeMerchant($status);   // 2% MDR
        $m->update(['business_name' => $name, 'mcc' => $mcc, 'city' => $city, 'business_type' => config('bangla_qr.mcc')[$mcc]]);

        return $m;
    }

    private function pay(Merchant $m, float $amount, $when = null, array $over = []): Transaction
    {
        return app(PaymentService::class)->record($m, $over + [
            'psp_ref' => 'T'.uniqid('', true), 'amount' => $amount, 'channel' => 'bkash', 'status' => 'success', 'paid_at' => $when ?? now(),
        ]);
    }

    private function data(string $range = '30d', array $f = []): array
    {
        $a = app(Analytics::class);

        return $a->build($a->period($range), $a->filters($f['channel'] ?? null, $f['mcc'] ?? null, $f['city'] ?? null));
    }

    private function insightTexts(array $d): array
    {
        return array_column($d['insights'], 1);
    }

    /** Alpha Mart (Dhaka, grocery): 1000 bKash + 3000 card. Beta Cafe (Sylhet, restaurant): 500 Nagad. */
    private function standardData(): array
    {
        $alpha = $this->shop();
        $beta = $this->shop('Beta Cafe', '5812', 'Sylhet');
        $this->pay($alpha, 1000, now()->subDays(2), ['channel' => 'bkash']);
        $this->pay($alpha, 3000, now()->subDays(2), ['channel' => 'card']);
        $this->pay($beta, 500, now()->subDays(2), ['channel' => 'nagad']);

        return [$alpha, $beta];
    }

    public function test_only_admins_can_open_analytics(): void
    {
        $this->actingAs($this->makeUser(User::ADMIN))->get('/admin/analytics')->assertOk()->assertSee('Business analytics');
        $this->actingAs($this->makeUser(User::ADMIN))->get('/admin')->assertSee('Analytics');
        $this->actingAs($this->makeUser(User::ADMIN))->get('/admin/analytics/export')->assertOk();

        foreach ([User::STAFF, User::MANAGER, User::RISK, User::ACCOUNTS, User::OFFICER, User::MERCHANT, User::CUSTOMER] as $role) {
            $this->actingAs($this->makeUser($role))->get('/admin/analytics')->assertForbidden();
            $this->actingAs($this->makeUser($role))->get('/admin/analytics/export')->assertForbidden();
        }
        $this->actingAs($this->makeUser(User::STAFF))->get('/staff')->assertDontSee('Analytics');
    }

    public function test_headline_numbers_and_their_change_against_the_previous_period(): void
    {
        $m = $this->shop();
        $this->pay($m, 1000, now()->subDays(2), ['channel' => 'bkash']);
        $this->pay($m, 3000, now()->subDays(2), ['channel' => 'card']);
        $this->pay($m, 500, now()->subDays(2), ['channel' => 'card', 'status' => 'failed']);
        $this->pay($m, 2000, now()->subDays(40));                                    // the previous 30 days

        $d = $this->data();
        $this->assertSame(4000.0, $d['cur']['gpv']);
        $this->assertSame([2, 3], [$d['cur']['ok'], $d['cur']['attempts']]);
        $this->assertSame(80.0, $d['cur']['revenue']);                               // 2% of 4000
        $this->assertEqualsWithDelta(2.0, $d['cur']['take'], 0.001);
        $this->assertEqualsWithDelta(66.67, $d['cur']['rate'], 0.01);
        $this->assertSame(2000.0, $d['cur']['avg']);
        $this->assertSame(2000.0, $d['prev']['gpv']);

        $this->actingAs($this->makeUser(User::ADMIN))->get('/admin/analytics')->assertOk()
            ->assertSee('Payment volume (GPV)')->assertSee('৳4,000')
            ->assertSee('+100.0% vs previous period')                                // volume, revenue and payments all doubled
            ->assertSee('66.7%')->assertSee('−33.3 pts vs previous period')
            ->assertSee('Take rate 2.00% of volume')->assertSee('2 successful payments')->assertSee('3 attempts')
            ->assertSee('Active merchants')->assertSee('No change vs previous period')
            ->assertSee('Average ticket')->assertSee('৳2,000');
    }

    public function test_refunds_reduce_net_revenue_and_set_the_refund_rate(): void
    {
        $m = $this->shop();
        $first = $this->pay($m, 1000, now()->subDays(2));
        $this->pay($m, 3000, now()->subDays(2));

        $refund = app(RefundService::class)->request($first, 500, 'Returned', $m->user, 'merchant');   // MDR share 10 goes back to the merchant
        app(RefundService::class)->decide($refund, 'approve', $this->makeUser(User::ACCOUNTS), null);

        $d = $this->data();
        $this->assertSame(70.0, $d['cur']['revenue']);                               // 80 MDR less 10 returned
        $this->assertEqualsWithDelta(12.5, $d['cur']['refundRate'], 0.001);
        $this->assertContains('Refunds are 12.5% of volume.', $this->insightTexts($d));

        $this->actingAs($this->makeUser(User::ADMIN))->get('/admin/analytics')->assertSee('৳70')->assertSee('12.50%')->assertSee('৳500 across 1 refund');
    }

    public function test_channel_category_and_city_filters_narrow_the_payment_figures(): void
    {
        $this->standardData();

        $this->assertSame(4500.0, $this->data()['cur']['gpv']);
        $this->assertSame(500.0, $this->data('30d', ['channel' => 'nagad'])['cur']['gpv']);
        $this->assertSame(500.0, $this->data('30d', ['mcc' => '5812'])['cur']['gpv']);
        $this->assertSame(500.0, $this->data('30d', ['city' => 'Sylhet'])['cur']['gpv']);
        $this->assertSame(4000.0, $this->data('30d', ['city' => 'Dhaka'])['cur']['gpv']);
        $this->assertSame(4500.0, $this->data('30d', ['channel' => 'paypal', 'mcc' => '0000'])['cur']['gpv'], 'unknown filter values are ignored');

        $empty = $this->data('30d', ['mcc' => '5411', 'city' => 'Sylhet']);
        $this->assertSame(0.0, $empty['cur']['gpv']);
        $this->assertSame(['No payments in this period with the current filters.'], $this->insightTexts($empty));

        $this->actingAs($this->makeUser(User::ADMIN))->get('/admin/analytics?channel=nagad')->assertOk()->assertSee('৳500')->assertDontSee('৳4,500');
    }

    public function test_the_previous_period_lines_up_with_the_current_one(): void
    {
        $m = $this->shop();
        $this->pay($m, 700, now());
        $this->pay($m, 300, now()->subDays(7));                                      // same weekday, one period (7 days) earlier

        $t = $this->data('7d')['trend'];

        $this->assertCount(7, $t['labels']);
        $this->assertSame(700.0, $t['gpv']['cur'][6]);
        $this->assertSame(300.0, $t['gpv']['prev'][6]);
        $this->assertSame(0.0, $t['gpv']['cur'][0]);
    }

    public function test_long_periods_are_rolled_up_without_losing_money(): void
    {
        $m = $this->shop();
        foreach ([10, 25, 40, 70, 85] as $i => $days) {
            $this->pay($m, 100 * ($i + 1), now()->subDays($days));
        }

        $week = $this->data('90d');
        $this->assertSame('week', $week['period']['gran']);
        $this->assertSame(1500.0, array_sum($week['trend']['gpv']['cur']));
        $this->assertStringStartsWith('w/c ', $week['trend']['labels'][0]);
        $this->assertLessThanOrEqual(14, count($week['trend']['labels']));

        $month = $this->data('365d');
        $this->assertSame('month', $month['period']['gran']);
        $this->assertSame(1500.0, array_sum($month['trend']['gpv']['cur']));
        $this->assertMatchesRegularExpression("/^[A-Z][a-z]{2} '\d{2}$/", $month['trend']['labels'][0]);

        $this->assertSame('day', $this->data('7d')['period']['gran']);
        $this->assertSame('day', $this->data('30d')['period']['gran']);
    }

    public function test_charts_are_rendered_and_the_trend_exports_to_csv(): void
    {
        $m = $this->shop();
        $this->pay($m, 1000, now()->subDays(2));
        $this->pay($m, 3000, now()->subDays(2));
        $this->pay($m, 500, now()->subDays(2), ['status' => 'failed']);
        $admin = $this->makeUser(User::ADMIN);

        $this->actingAs($admin)->get('/admin/analytics')->assertOk()
            ->assertSee('<svg viewBox="0 0 640 230"', false)->assertSee('aria-label="Payment volume over time"', false)
            ->assertSee('aria-label="Success rate over time"', false)->assertSee('shown by day');

        $csv = $this->actingAs($admin)->get('/admin/analytics/export')->assertOk()->streamedContent();
        $lines = array_values(array_filter(explode("\n", trim($csv))));
        $this->assertCount(32, $lines, 'a title row, a header row and 30 days');
        $this->assertStringContainsString('Payment volume (BDT)', $lines[1]);
        $this->assertNotEmpty(array_filter($lines, fn ($l) => str_contains($l, ',4000,2,3,')), 'the day with the payments');
    }

    public function test_the_channel_table_and_donut(): void
    {
        $this->standardData();
        $d = $this->data();

        $this->assertSame(['Card', 'bKash', 'Nagad'], array_column($d['mix']['channels'], 'label'));
        $this->assertEqualsWithDelta(66.67, $d['mix']['channels'][0]['share'], 0.01);
        $this->assertEqualsWithDelta(22.22, $d['mix']['channels'][1]['share'], 0.01);
        $this->assertSame(3000.0, $d['mix']['channels'][0]['avg']);

        $this->actingAs($this->makeUser(User::ADMIN))->get('/admin/analytics')->assertSee('By channel')->assertSee('67%')->assertSee('22%')->assertSee('11%')->assertSee('aria-label="Volume by channel"', false);
    }

    public function test_payments_are_split_by_where_they_came_from(): void
    {
        $m = $this->shop();
        $customer = User::create(['name' => 'Rahim', 'email' => 'r@example.test', 'phone' => '01711482482', 'password' => 'password', 'role' => User::CUSTOMER]);
        $client = ApiClient::create(['name' => 'Acme Pay', 'key_prefix' => 'x', 'key_hash' => hash('sha256', 'k'), 'scopes' => ['qr:create']]);
        $bill = app(QrIssuer::class)->issue($m, 'dynamic', 'Bill', 500.0, 30, $client, 'ext-1');

        $this->pay($m, 1000);                                                       // arrives through the switch
        $this->pay($m, 500, null, ['customer_id' => $customer->id]);                // paid in the customer portal
        $this->pay($m, 500, null, ['qr_reference' => $bill->reference]);            // paid on a partner's QR

        $shares = array_column($this->data()['mix']['sources'], 'share', 'label');

        $this->assertEqualsWithDelta(50.0, $shares['PSP / switch'], 0.01);
        $this->assertEqualsWithDelta(25.0, $shares['Customer portal'], 0.01);
        $this->assertEqualsWithDelta(25.0, $shares['Partner API QR'], 0.01);
    }

    public function test_category_and_city_breakdowns(): void
    {
        $this->standardData();
        $mix = $this->data()['mix'];

        $this->assertSame('Grocery & supermarkets', $mix['categories'][0]['label']);
        $this->assertEqualsWithDelta(88.89, $mix['categories'][0]['share'], 0.01);
        $this->assertSame(['Dhaka', 'Sylhet'], array_column($mix['cities'], 'label'));

        $this->actingAs($this->makeUser(User::ADMIN))->get('/admin/analytics')->assertSee('Grocery &amp; supermarkets', false)->assertSee('Sylhet');
    }

    public function test_concentration_of_volume_in_few_merchants(): void
    {
        $this->standardData();
        $m = $this->data()['merchants'];

        $this->assertEqualsWithDelta(88.89, $m['top1'], 0.01);
        $this->assertSame('Alpha Mart', $m['top1Name']);
        $this->assertEqualsWithDelta(100.0, $m['top10'], 0.01);
        $this->assertSame([1, 2], [$m['pareto'], $m['payingMerchants']]);
        $this->assertSame(['Alpha Mart', 'Beta Cafe'], array_column($m['top'], 'name'));
        $this->assertContains('Alpha Mart alone is 89% of volume. Losing them would hurt.', $this->insightTexts($this->data()));
    }

    public function test_onboarding_funnel_for_applications_created_in_the_period(): void
    {
        $this->shop('Draft', status: 'draft');
        $this->shop('Pending', status: 'pending');
        $paid = $this->shop('Paid');
        $this->shop('Idle');
        $rejected = $this->shop('Rejected', status: 'rejected');
        $paid->update(['onboarded_by' => $this->makeUser(User::OFFICER)->id]);
        $this->pay($paid, 100);

        $m = $this->data()['merchants'];

        $this->assertSame([5, 4, 2, 1], array_column($m['funnel'], 'n'));
        $this->assertSame([100.0, 80.0, 40.0, 20.0], array_column($m['funnel'], 'pct'));
        $this->assertSame(1, $m['rejected']);
        $this->assertSame([1, 4], [$m['viaDashboard'], $m['selfRegistered']]);

        $this->actingAs($this->makeUser(User::ADMIN))->get('/admin/analytics')->assertSee('Onboarding funnel')->assertSee('Took a first payment')->assertSee('1 lodged by officers and staff', false);
    }

    public function test_cohort_retention_by_first_payment_month(): void
    {
        $m2 = now()->startOfMonth()->subMonthsNoOverflow(2);
        $m1 = now()->startOfMonth()->subMonthNoOverflow();
        [$a, $b, $c, $old] = [$this->shop('A'), $this->shop('B'), $this->shop('C'), $this->shop('Old')];

        $this->pay($a, 100, $m2->copy()->addDays(3));      // A: first payment two months ago, then every month since
        $this->pay($a, 100, $m1->copy()->addDays(3));
        $this->pay($a, 100, now());
        $this->pay($b, 100, $m2->copy()->addDays(5));      // B: paid once, then stopped
        $this->pay($c, 100, $m1->copy()->addDays(10));     // C: first payment last month, nothing since
        $this->pay($old, 100, now()->subMonths(8));        // before the six-month window, so not in any cohort

        $rows = $this->data()['merchants']['cohorts']['rows'];

        $this->assertCount(6, $rows);
        $this->assertSame($m2->format("M 'y"), $rows[3]['label']);
        $this->assertSame(2, $rows[3]['size']);
        $this->assertEquals([100, 50, 50], $rows[3]['cells']);
        $this->assertSame(1, $rows[4]['size']);
        $this->assertEquals([100, 0], $rows[4]['cells']);
        $this->assertSame(0, $rows[5]['size']);
        $this->assertSame([null], $rows[5]['cells']);
        $this->assertSame(0, $rows[0]['size']);

        $this->actingAs($this->makeUser(User::ADMIN))->get('/admin/analytics')->assertSee('Retention by first-payment month')->assertSee('50%');
    }

    public function test_dormant_and_never_paid_merchants(): void
    {
        $dormant = $this->shop('Dormant');
        $this->shop('Never');
        $live = $this->shop('Live');
        $this->shop('Pending', status: 'pending');
        $this->pay($dormant, 100, now()->subDays(40));
        $this->pay($live, 100);

        $d = $this->data();

        $this->assertSame([2, 1], [$d['merchants']['dormant'], $d['merchants']['neverPaid']]);
        $this->assertContains('2 approved merchants have taken no payment in 30 days.', $this->insightTexts($d));
    }

    public function test_customer_metrics(): void
    {
        $m = $this->shop();
        $c = fn (string $n) => User::create(['name' => $n, 'email' => $n.'@example.test', 'phone' => '0171100'.random_int(1000, 9999), 'password' => 'password', 'role' => User::CUSTOMER]);
        [$c1, $c2, $c3] = [$c('one'), $c('two'), $c('three')];

        $this->pay($m, 100, null, ['customer_id' => $c1->id]);
        $this->pay($m, 200, null, ['customer_id' => $c1->id]);
        $this->pay($m, 300, null, ['customer_id' => $c2->id]);
        $this->pay($m, 400, null, ['customer_id' => $c3->id]);
        $this->pay($m, 150, now()->subDays(40), ['customer_id' => $c3->id]);         // c3's first ever payment is in the previous period

        $x = $this->data()['customers'];

        $this->assertSame(3, $x['active']);
        $this->assertSame(1, $x['prevActive']);
        $this->assertSame(2, $x['new']);                                              // c1 and c2
        $this->assertSame(4, $x['payments']);
        $this->assertSame(33.3, $x['repeatRate']);                                    // only c1 paid twice
        $this->assertSame(1.3, $x['perPayer']);
        $this->assertEqualsWithDelta(333.33, $x['spendPerPayer'], 0.01);
        $this->assertSame([3, 3], [$x['signups'], $x['total']]);
    }

    public function test_refund_dispute_and_settlement_service_metrics(): void
    {
        $m = $this->shop();
        $accounts = $this->makeUser(User::ACCOUNTS);
        $customer = User::create(['name' => 'Rahim', 'email' => 'r@example.test', 'phone' => '01711482482', 'password' => 'password', 'role' => User::CUSTOMER]);
        $customerTxns = collect(range(1, 4))->map(fn () => $this->pay($m, 100, null, ['customer_id' => $customer->id]));
        $plain = $this->pay($m, 1000);

        foreach ([0, 1] as $i) {
            Dispute::create(['reference' => 'DSP-T-'.$i, 'transaction_id' => $customerTxns[$i]->id, 'user_id' => $customer->id, 'merchant_id' => $m->id, 'reason' => 'other', 'status' => 'open']);
        }
        $closed = Dispute::first();
        $closed->forceFill(['created_at' => now()->subHours(10), 'status' => 'resolved', 'handled_at' => now()])->save();

        $refunds = app(RefundService::class);
        $decided = $refunds->request($plain, 100, 'Returned', $m->user, 'merchant');
        $refunds->decide($decided, 'approve', $accounts, null);
        $decided->forceFill(['created_at' => now()->subHours(6)])->save();
        $refunds->request($plain, 50, 'Still waiting', $m->user, 'merchant');

        Settlement::create(['reference' => 'STL-T-1', 'merchant_id' => $m->id, 'period_end' => now()->subDays(2), 'net_amount' => 900, 'status' => 'paid', 'paid_at' => now()]);
        Settlement::create(['reference' => 'STL-T-2', 'merchant_id' => $m->id, 'net_amount' => 100, 'status' => 'pending']);
        Settlement::create(['reference' => 'STL-T-3', 'merchant_id' => $m->id, 'net_amount' => 100, 'status' => 'held']);

        $s = $this->data()['service'];

        $this->assertSame(2, $s['disputes']['opened']);
        $this->assertSame(1, $s['disputes']['open']);
        $this->assertSame(50.0, $s['disputes']['rate']);                              // 2 disputes over 4 customer payments
        $this->assertSame(10.0, $s['disputes']['resolveHours']);
        $this->assertSame(6.0, $s['refundDecisionHours']);
        $this->assertSame(1, $s['refundsOpen']);
        $this->assertSame(1, $s['settlements']['paidCount']);
        $this->assertSame(900.0, $s['settlements']['paidNet']);
        $this->assertSame(2.0, $s['settlements']['lagDays']);
        $this->assertSame([1, 1], [$s['settlements']['awaitingApproval'], $s['settlements']['held']]);
        $this->assertGreaterThan(0, $s['settlements']['payable']);

        $this->actingAs($this->makeUser(User::ADMIN))->get('/admin/analytics')->assertSee('Disputes opened')->assertSee('50.00% of customer payments')->assertSee('2 d')->assertSee('10 h', false);
    }

    public function test_team_performance_and_onboarding_sla(): void
    {
        $officer = $this->makeUser(User::OFFICER);
        OfficerProfile::create(['user_id' => $officer->id, 'employee_id' => 'OFF-1042', 'branch' => 'Mirpur', 'city' => 'Dhaka']);
        $mine = fn (string $n, string $status, array $o = []) => tap($this->shop($n, status: $status), fn ($m) => $m->update(['onboarded_by' => $officer->id] + $o));

        $approved = $mine('Won A', 'approved', ['reviewed_at' => now()]);
        $mine('Won B', 'approved', ['reviewed_at' => now()]);
        $mine('Open C', 'pending');
        app(QrIssuer::class)->issue($approved, 'static', 'Counter', null, null, null, null, null, null, $officer->id);
        $this->pay($approved, 1000);

        $this->shop('Fast', status: 'approved')->update(['submitted_at' => now()->subHours(10), 'reviewed_at' => now()]);
        $this->shop('Slow', status: 'rejected')->update(['submitted_at' => now()->subHours(100), 'reviewed_at' => now()]);
        $this->shop('Late', status: 'pending')->update(['submitted_at' => now()->subDays(3)]);

        $t = $this->data()['team'];

        $row = $t['officers'][0];
        $this->assertSame(['OFF-1042', 3, 2, 67, 1, 1000.0], [$row['employee'], $row['applications'], $row['approvals'], $row['rate'], $row['qr'], $row['gpv']]);
        $this->assertSame([2, 55.0, 50, 2, 1], [$t['sla']['decided'], $t['sla']['avgHours'], $t['sla']['withinPct'], $t['sla']['queue'], $t['sla']['overdue']]);
        $this->assertContains('1 application is past the 48-hour onboarding SLA.', $this->insightTexts($this->data()));
    }

    public function test_partner_api_activity(): void
    {
        $m = $this->shop();
        $client = ApiClient::create(['name' => 'Acme Pay', 'key_prefix' => 'x', 'key_hash' => hash('sha256', 'k'), 'scopes' => ['qr:create']]);
        $paid = app(QrIssuer::class)->issue($m, 'dynamic', 'Paid bill', 500.0, 30, $client, 'a');
        app(QrIssuer::class)->issue($m, 'dynamic', 'Unpaid bill', 200.0, 30, $client, 'b');
        $this->pay($m, 500, null, ['qr_reference' => $paid->reference]);
        $client->deliveries()->create(['event' => 'payment.succeeded', 'payload' => [], 'status' => 'delivered']);
        $client->deliveries()->create(['event' => 'payment.succeeded', 'payload' => [], 'status' => 'failed']);

        $row = $this->data()['partners'][0];

        $this->assertSame(['Acme Pay', 2, 1, 500.0, 2, 1], [$row['name'], $row['qr'], $row['paid'], $row['gpv'], $row['webhooks'], $row['webhookOk']]);
        $this->actingAs($this->makeUser(User::ADMIN))->get('/admin/analytics')->assertSee('Acme Pay')->assertSee('1 of 2 (50%)');
    }

    public function test_the_weekday_and_hour_heatmap_finds_the_busiest_slot(): void
    {
        $m = $this->shop();
        $monday = now()->startOfWeek(Carbon::MONDAY)->subWeek();
        foreach ([5, 20, 40] as $minute) {
            $this->pay($m, 100, $monday->copy()->setTime(14, $minute));
        }
        $this->pay($m, 100, $monday->copy()->addDay()->setTime(9, 10));

        $heat = $this->data()['heat'];

        $this->assertSame(3, $heat['cells'][1][14]['n']);                             // Monday 14:00
        $this->assertSame(300.0, $heat['cells'][1][14]['gpv']);
        $this->assertSame(1, $heat['cells'][2][9]['n']);                              // Tuesday 09:00
        $this->assertSame(3, $heat['max']);
        $this->assertSame('Mon 14:00', $heat['peak']);

        $this->actingAs($this->makeUser(User::ADMIN))->get('/admin/analytics')->assertSee('busiest: Mon 14:00')->assertSee('APP_TIMEZONE=Asia/Dhaka');
    }

    public function test_an_empty_system_still_renders_and_exports(): void
    {
        $admin = $this->makeUser(User::ADMIN);

        $this->actingAs($admin)->get('/admin/analytics')->assertOk()
            ->assertSee('No payments in this period with the current filters.')->assertSee('<svg', false)->assertSee('৳0')->assertSee('No acquiring officers yet.')->assertSee('No API clients yet.');

        $csv = $this->actingAs($admin)->get('/admin/analytics/export')->assertOk()->streamedContent();
        $this->assertCount(32, array_values(array_filter(explode("\n", trim($csv)))));
    }

    public function test_period_selection(): void
    {
        $a = app(Analytics::class);

        $seven = $a->period('7d');
        $this->assertSame([7, 'day'], [$seven['days'], $seven['gran']]);
        $this->assertTrue($seven['prevTo']->lt($seven['from']));
        $this->assertSame(7, (int) $seven['prevFrom']->diffInDays($seven['from']));

        $this->assertSame('week', $a->period('90d')['gran']);
        $this->assertSame('month', $a->period('365d')['gran']);

        $last = $a->period('lastmonth');
        $this->assertSame(1, $last['from']->day);
        $this->assertSame($last['from']->daysInMonth, $last['days']);

        $custom = $a->period('custom', '2025-01-01', '2025-01-31');
        $this->assertSame([31, '1 Jan to 31 Jan 2025'], [$custom['days'], $custom['label']]);
        $this->assertSame('1 Jan to 1 Feb 2025', $a->period('custom', '2025-02-01', '2025-01-01')['label'], 'reversed dates are swapped');
        $this->assertSame(730, $a->period('custom', '2000-01-01', '2025-01-31')['days'], 'very long ranges are clamped');
        $this->assertSame('30d', $a->period('bogus')['range']);
    }

    public function test_the_page_accepts_dates_and_rejects_nonsense(): void
    {
        $admin = $this->makeUser(User::ADMIN);

        $this->actingAs($admin)->get('/admin/analytics?range=bogus')->assertSessionHasErrors('range');
        $this->actingAs($admin)->get('/admin/analytics?from=not-a-date')->assertSessionHasErrors('from');
        $this->actingAs($admin)->get('/admin/analytics?from=2025-01-01&to=2025-01-31')->assertOk()->assertSee('1 Jan to 31 Jan 2025')->assertSee('31 days');
        $this->actingAs($admin)->get('/admin/analytics?range=mtd')->assertOk()->assertSee('This month');
    }

    public function test_insights_call_out_drops_in_volume_and_success_rate(): void
    {
        $m = $this->shop();
        $this->pay($m, 2000, now()->subDays(40));
        $this->pay($m, 2000, now()->subDays(41));
        $this->pay($m, 1000, now()->subDays(2));
        $this->pay($m, 500, now()->subDays(2), ['status' => 'failed']);

        $texts = $this->insightTexts($this->data());

        $this->assertContains('Payment volume is down 75.0% on the previous period (৳1,000 against ৳4,000).', $texts);
        $this->assertContains('Success rate fell 50.0 points to 50.0%.', $texts);
        $this->assertContains('bKash carries 100% of volume.', $texts);
    }

    public function test_line_chart_builds_escaped_svg_with_tooltips_and_nice_axes(): void
    {
        $svg = Charts::line(['a', '<b>'], [['name' => 'x', 'values' => [1000, 4000], 'class' => 'ch-cur', 'area' => true]], ['fmt' => fn ($v) => '৳'.number_format($v)]);

        $this->assertStringContainsString('<polyline class="ch-cur"', $svg);
        $this->assertStringContainsString('<polygon class="ch-area"', $svg);
        $this->assertStringContainsString('৳5,000', $svg);                            // 4000 rounds up to a 5000 axis
        $this->assertStringContainsString('<title>&lt;b&gt;: ৳4,000</title>', $svg);   // label escaped
        $this->assertStringNotContainsString('<b>', $svg);

        $flat = Charts::line(['a', 'b'], [['name' => 'x', 'values' => [0, 0]]]);
        $this->assertStringContainsString('<svg', $flat);                              // all-zero data does not divide by zero
        $this->assertStringContainsString('<circle', Charts::line(['a'], [['name' => 'x', 'values' => [5]]]));
    }

    public function test_donut_and_sparkline(): void
    {
        $donut = Charts::donut([['label' => 'A', 'value' => 75], ['label' => 'B', 'value' => 25]], '৳1M');
        $this->assertStringContainsString('stroke-dasharray="75 25"', $donut);
        $this->assertStringContainsString('<title>B: 25%</title>', $donut);
        $this->assertStringContainsString('৳1M', $donut);
        $this->assertStringNotContainsString('stroke-dasharray', Charts::donut([['label' => 'A', 'value' => 0]]));

        $this->assertSame('', Charts::spark([5]));
        $this->assertStringContainsString('<polyline', Charts::spark([1, 3, 2]));
    }
}
