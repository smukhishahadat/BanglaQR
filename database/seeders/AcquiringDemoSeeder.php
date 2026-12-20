<?php

namespace Database\Seeders;

use App\Models\QrCode;
use App\Models\User;
use App\Services\BanglaQrGenerator;
use App\Services\PaymentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Adds the risk officer plus merchants that trip the exception reports. Safe to run on an existing install. */
class AcquiringDemoSeeder extends Seeder
{
    public function run(PaymentService $payments, BanglaQrGenerator $qr): void
    {
        if (User::whereIn('email', ['risk@bangla-qr.test', 'officer@bangla-qr.test', 'mobilehub@bangla-qr.test'])->exists()) {
            return;
        }

        $admin = User::where('role', User::ADMIN)->first();
        User::create(['name' => 'Imtiaz Officer', 'email' => 'risk@bangla-qr.test', 'phone' => '01700000004', 'password' => 'password', 'role' => User::RISK]);

        // Approved merchant with a failure spike and one very large payment.
        $hub = $this->merchant('mobilehub@bangla-qr.test', 'Imran Khan', 'Banani Mobile Hub', '5732', 'approved', $admin);
        $static = $hub->qrCodes()->create(['type' => QrCode::TYPE_STATIC, 'label' => 'Shop counter', 'status' => QrCode::ACTIVE, 'payload' => $qr->build($hub)]);

        foreach (range(1, 14) as $i) {
            $payments->record($hub, [
                'psp_ref' => 'RISK'.strtoupper(Str::random(12)),
                'amount' => [800, 1500, 2200, 3100][array_rand([0, 1, 2, 3])],
                'channel' => ['bkash', 'nagad', 'rocket'][array_rand([0, 1, 2])],
                'status' => $i % 5 < 3 ? 'failed' : 'success',   // roughly half fail
                'qr_code_id' => $static->id,
                'payer_account' => '01'.random_int(300000000, 999999999),
                'paid_at' => now()->subDays(random_int(0, 5))->setTime(random_int(9, 20), random_int(0, 59)),
            ]);
        }

        $payments->record($hub, [
            'psp_ref' => 'RISK'.strtoupper(Str::random(12)), 'amount' => 85000, 'channel' => 'bank_app', 'status' => 'success',
            'qr_code_id' => $static->id, 'payer_name' => 'Unknown payer', 'payer_account' => '01'.random_int(300000000, 999999999),
            'paid_at' => now()->subHours(3),
        ]);

        // Suspended merchant so the reactivate flow can be tried.
        $old = $this->merchant('oldtown@bangla-qr.test', 'Shafiq Mia', 'Old Town Mobile Recharge', '4814', 'suspended', $admin);
        $old->update(['review_note' => 'Chargeback review in progress', 'reviewed_by' => $admin?->id, 'reviewed_at' => now()->subDays(2)]);
    }

    private function merchant(string $email, string $owner, string $business, string $mcc, string $status, ?User $admin)
    {
        $user = User::create(['name' => $owner, 'email' => $email, 'phone' => '0172'.random_int(1000000, 9999999), 'password' => 'password', 'role' => User::MERCHANT]);

        $m = $user->merchant()->create([
            'business_name' => $business, 'business_type' => config('bangla_qr.mcc')[$mcc], 'mcc' => $mcc,
            'trade_license_no' => 'TL-'.random_int(100000, 999999), 'nid_no' => (string) random_int(1000000000, 9999999999),
            'phone' => $user->phone, 'address' => 'Road '.random_int(1, 30), 'city' => 'Dhaka', 'status' => $status,
            'mdr_percent' => config('bangla_qr.default_mdr'),
            'bank_name' => 'Islami Bank Bangladesh PLC', 'bank_branch' => 'Dhaka Main', 'bank_account_name' => $business,
            'bank_account_no' => (string) random_int(1000000000000, 9999999999999),
            'reviewed_by' => $admin?->id, 'reviewed_at' => now()->subDays(40),
        ]);
        $m->forceFill(['created_at' => now()->subDays(45)])->save();

        return $m;
    }
}
