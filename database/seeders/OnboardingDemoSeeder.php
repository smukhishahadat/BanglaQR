<?php

namespace Database\Seeders;

use App\Models\Merchant;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Adds the onboarding manager and a realistic application queue. Safe to run on an existing install. */
class OnboardingDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (User::where('email', 'manager@bangla-qr.test')->exists()) {
            return;
        }

        $manager = User::create(['name' => 'Farhana Manager', 'email' => 'manager@bangla-qr.test', 'phone' => '01700000003', 'password' => 'password', 'role' => User::MANAGER]);
        $staff = User::where('role', User::STAFF)->first();

        // [business, owner, mcc, city, hours waiting, assigned?, kyc checks done, status]
        $queue = [
            ['Mirpur Pharmacy Plus', 'Jahid Alam', '5912', 'Dhaka', 70, true, 2, 'pending'],
            ['Chattogram Fashion Hub', 'Rumana Islam', '5651', 'Chattogram', 52, false, 0, 'pending'],
            ['Uttara Tech Mart', 'Sabbir Ahmed', '5732', 'Dhaka', 30, true, 4, 'pending'],
            ['Bashundhara Sweets', 'Mitu Das', '5812', 'Dhaka', 9, false, 0, 'pending'],
            ['Khulna Study Centre', 'Habib Mia', '8299', 'Khulna', 3, false, 0, 'pending'],
            ['Rajshahi Mango Stall', 'Nazmul Sheikh', '5411', 'Rajshahi', 40, true, 3, 'info_requested'],
        ];

        foreach ($queue as $i => [$business, $owner, $mcc, $city, $hours, $assigned, $kyc, $status]) {
            $user = User::create([
                'name' => $owner, 'email' => 'applicant'.($i + 1).'@bangla-qr.test', 'phone' => '0172000000'.($i + 1),
                'password' => 'password', 'role' => User::CUSTOMER,
            ]);

            $m = $user->merchant()->create([
                'business_name' => $business, 'business_type' => config('bangla_qr.mcc')[$mcc], 'mcc' => $mcc,
                'trade_license_no' => 'TL-'.random_int(100000, 999999), 'nid_no' => (string) random_int(1000000000, 9999999999),
                'phone' => $user->phone, 'address' => 'Plot '.random_int(1, 60).', Main Road', 'city' => $city,
                'status' => $status, 'mdr_percent' => config('bangla_qr.default_mdr'),
                'bank_name' => 'Janata Bank PLC', 'bank_account_name' => $business, 'bank_account_no' => (string) random_int(1000000000000, 9999999999999),
                'assigned_to' => $assigned ? $staff?->id : null, 'assigned_at' => $assigned ? now()->subHours($hours - 2) : null,
                'review_note' => $status === 'info_requested' ? 'The trade licence photo is unreadable. Please correct the licence number.' : null,
                'kyc_checks' => $kyc ? collect(array_keys(config('bangla_qr.onboarding.kyc')))->take($kyc)->mapWithKeys(fn ($k) => [$k => true])->all() : null,
            ]);

            $m->forceFill(['created_at' => now()->subHours($hours)])->save();
            $m->logEvent('submitted', 'Application submitted online.', $user)->forceFill(['created_at' => now()->subHours($hours)])->save();
            if ($assigned && $staff) {
                $m->logEvent('assigned', "Assigned to {$staff->name}", $manager);
            }
            if ($status === 'info_requested') {
                $m->logEvent('info_requested', $m->review_note, $manager);
            }
        }
    }
}
