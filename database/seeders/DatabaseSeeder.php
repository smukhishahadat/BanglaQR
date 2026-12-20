<?php

namespace Database\Seeders;

use App\Models\Merchant;
use App\Models\QrCode;
use App\Models\Settlement;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BanglaQrGenerator;
use App\Services\PaymentService;
use App\Services\SettlementService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(PaymentService $payments, SettlementService $settlements, BanglaQrGenerator $qr): void
    {
        $admin = User::create(['name' => 'Rahim Admin', 'email' => 'admin@bangla-qr.test', 'phone' => '01700000001', 'password' => 'password', 'role' => User::ADMIN]);
        User::create(['name' => 'Nusrat Staff', 'email' => 'staff@bangla-qr.test', 'phone' => '01700000002', 'password' => 'password', 'role' => User::STAFF]);

        $merchants = [
            ['merchant@bangla-qr.test', 'Karim Uddin', 'Panshi Fresh Grocery', '5411', 'Dhaka', 'approved', '01711000001'],
            ['spice@bangla-qr.test', 'Salma Begum', 'Sylhet Spice Kitchen', '5812', 'Sylhet', 'approved', '01711000002'],
            ['books@bangla-qr.test', 'Tanvir Hasan', 'Nilkhet Book House', '5942', 'Dhaka', 'pending', '01711000003'],
        ];

        foreach ($merchants as [$email, $owner, $business, $mcc, $city, $status, $phone]) {
            $user = User::create(['name' => $owner, 'email' => $email, 'phone' => $phone, 'password' => 'password', 'role' => User::MERCHANT]);

            $merchant = $user->merchant()->create([
                'business_name' => $business,
                'business_type' => config('bangla_qr.mcc')[$mcc],
                'mcc' => $mcc,
                'trade_license_no' => 'TL-'.random_int(100000, 999999),
                'nid_no' => (string) random_int(1000000000, 9999999999),
                'phone' => $phone,
                'address' => 'House '.random_int(1, 90).', Road '.random_int(1, 20),
                'city' => $city,
                'status' => $status,
                'mdr_percent' => config('bangla_qr.default_mdr'),
                'bank_name' => 'Sonali Bank PLC',
                'bank_branch' => $city.' Main Branch',
                'bank_account_name' => $business,
                'bank_account_no' => (string) random_int(1000000000000, 9999999999999),
                'reviewed_by' => $status === 'approved' ? $admin->id : null,
                'reviewed_at' => $status === 'approved' ? now()->subDays(20) : null,
            ]);

            if ($status !== 'approved') {
                continue;
            }

            $static = $merchant->qrCodes()->create([
                'type' => QrCode::TYPE_STATIC, 'label' => 'Counter 1', 'status' => QrCode::ACTIVE,
                'payload' => $qr->build($merchant),
            ]);

            $ref = 'INV'.strtoupper(Str::random(10));
            $merchant->qrCodes()->create([
                'type' => QrCode::TYPE_DYNAMIC, 'label' => 'Table 4 bill', 'reference' => $ref, 'amount' => 1250,
                'status' => QrCode::ACTIVE, 'expires_at' => now()->addDays(2),
                'payload' => $qr->build($merchant, 1250.0, $ref),
            ]);

            $amounts = [120, 250, 350, 480, 600, 950, 1200, 1850, 2400];
            $channels = array_keys(config('bangla_qr.channels'));

            for ($i = 0; $i < 40; $i++) {
                $payments->record($merchant, [
                    'psp_ref' => 'SEED'.strtoupper(Str::random(12)),
                    'amount' => $amounts[array_rand($amounts)],
                    'channel' => $channels[array_rand($channels)],
                    'status' => random_int(1, 100) <= 8 ? Transaction::FAILED : Transaction::SUCCESS,
                    'qr_code_id' => $static->id,
                    'payer_name' => ['A. Rahman', 'S. Akter', 'M. Hossain', 'F. Khatun'][random_int(0, 3)],
                    'payer_account' => '01'.random_int(300000000, 999999999),
                    'paid_at' => now()->subDays(random_int(0, 11))->setTime(random_int(8, 21), random_int(0, 59)),
                ]);
            }
        }

        // Settle everything older than 5 days and mark the first batch as paid out.
        $settlements->generateForAll(now()->subDays(5)->endOfDay());
        Settlement::orderBy('id')->first()?->update([
            'status' => Settlement::PAID, 'bank_reference' => 'EFT-'.random_int(100000, 999999),
            'paid_at' => now()->subDay(), 'processed_by' => $admin->id,
        ]);

        $this->call(OnboardingDemoSeeder::class);
        $this->call(AcquiringDemoSeeder::class);
        $this->call(MakerCheckerDemoSeeder::class);
        $this->call(AccountsDemoSeeder::class);
        $this->call(PartnerApiDemoSeeder::class);
        $this->call(CustomerDemoSeeder::class);
        $this->call(MerchantPortalDemoSeeder::class);
        $this->call(AcquiringOfficerDemoSeeder::class);
    }
}
