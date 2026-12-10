<?php

namespace Database\Seeders;

use App\Models\Merchant;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Four dashboard-onboarded applications, one in each stage. Safe to run on an existing install. */
class MakerCheckerDemoSeeder extends Seeder
{
    public function run(): void
    {
        $maker = User::where('role', User::STAFF)->first();
        $manager = User::where('role', User::MANAGER)->first();

        if (! $maker || ! $manager || User::where('email', 'gulshan.garments@bangla-qr.test')->exists()) {
            return;
        }

        // [business, owner, mcc, stage, hours since submission]
        $apps = [
            ['Gulshan Garments', 'Rubel Mia', '5651', 'draft', null],
            ['Mohakhali Pharmacy', 'Nasima Akter', '5912', 'pending', 5],
            ['Dhanmondi Cafe', 'Arif Chowdhury', '5812', 'returned', 20],
            ['Farmgate Electronics', 'Mizanur Rahman', '5732', 'pending', 60],
        ];

        foreach ($apps as [$business, $owner, $mcc, $stage, $hours]) {
            $slug = strtolower(strtok($business, ' ')).'.'.strtolower(explode(' ', $business)[1] ?? 'shop');
            $user = User::create(['name' => $owner, 'email' => "{$slug}@bangla-qr.test", 'phone' => '0173'.random_int(1000000, 9999999), 'password' => 'password', 'role' => User::CUSTOMER]);

            $full = $stage !== 'draft';
            $m = $user->merchant()->create([
                'business_name' => $business, 'business_type' => config('bangla_qr.mcc')[$mcc], 'mcc' => $mcc, 'city' => 'Dhaka',
                'phone' => $user->phone,
                'address' => $full ? 'House '.random_int(1, 80).', Road '.random_int(1, 20) : null,
                'trade_license_no' => $full ? 'TL-'.random_int(100000, 999999) : null,
                'nid_no' => $full ? (string) random_int(1000000000, 9999999999) : null,
                'bank_name' => $full ? 'Dutch-Bangla Bank PLC' : null, 'bank_branch' => $full ? 'Dhaka Main' : null,
                'bank_account_name' => $full ? $business : null,
                'bank_account_no' => $full ? (string) random_int(1000000000000, 9999999999999) : null,
                'status' => Merchant::DRAFT, 'channel' => 'dashboard', 'onboarded_by' => $maker->id,
                'proposed_mdr' => 1.25, 'mdr_percent' => 1.25,
            ]);
            $m->logEvent('onboarded', "Started by {$maker->name} through the dashboard", $maker);

            if ($stage === 'draft') {
                continue;
            }

            $m->logEvent('submitted', 'Submitted to the onboarding manager', $maker);
            $m->forceFill(['status' => Merchant::PENDING, 'submitted_at' => now()->subHours($hours), 'created_at' => now()->subHours($hours + 2)])->save();

            if ($stage === 'returned') {
                $note = 'The trade licence number does not match the owner NID name. Please confirm the licence details.';
                $m->logEvent('returned', $note, $manager);
                $m->update(['status' => Merchant::RETURNED, 'reviewed_by' => $manager->id, 'reviewed_at' => now()->subHours(3), 'review_note' => $note]);
            }
        }
    }
}
