<?php

namespace Database\Seeders;

use App\Models\FieldVisit;
use App\Models\Merchant;
use App\Models\OfficerProfile;
use App\Models\TerminalRequest;
use App\Models\User;
use App\Services\QrIssuer;
use Illuminate\Database\Seeder;

/** A field Acquiring Officer with applications in every pipeline stage, a visit today, and open tasks. */
class AcquiringOfficerDemoSeeder extends Seeder
{
    public function run(QrIssuer $qrs): void
    {
        if (User::where('email', 'acquiring@bangla-qr.test')->exists()) {
            return;
        }

        $officer = User::create(['name' => 'Mizan Hossain', 'email' => 'acquiring@bangla-qr.test', 'phone' => '01700000006', 'password' => 'password', 'role' => User::OFFICER]);
        OfficerProfile::create([
            'user_id' => $officer->id, 'employee_id' => 'OFF-1042', 'branch' => 'Mirpur Branch', 'city' => 'Dhaka',
            'monthly_target' => 85, 'commission_per_approval' => 500, 'commission_per_qr' => 150,
        ]);

        $manager = User::where('role', User::MANAGER)->first();
        $allDocs = array_fill_keys(array_keys(config('bangla_qr.onboarding.documents')), true);

        $make = function (string $name, string $mcc, string $status, array $extra = [], int $ageDays = 0) use ($officer): Merchant {
            $slug = strtolower(preg_replace('/\W+/', '', $name));
            $user = User::create(['name' => $name.' owner', 'email' => "{$slug}@bangla-qr.test", 'phone' => '0171'.random_int(1000000, 9999999), 'password' => 'password', 'role' => User::MERCHANT]);

            $m = $user->merchant()->create($extra + [
                'business_name' => $name, 'business_type' => config('bangla_qr.mcc')[$mcc], 'mcc' => $mcc, 'phone' => $user->phone,
                'address' => 'Road '.random_int(1, 30).', Mirpur', 'city' => 'Dhaka', 'trade_license_no' => 'TL-'.random_int(100000, 999999),
                'nid_no' => (string) random_int(1000000000, 9999999999), 'bank_name' => 'Sonali Bank PLC', 'bank_account_name' => $name,
                'bank_account_no' => (string) random_int(1000000000000, 9999999999999), 'status' => $status, 'channel' => 'dashboard',
                'onboarded_by' => $officer->id, 'proposed_mdr' => 1.5, 'mdr_percent' => 1.5,
            ]);
            $m->logEvent('onboarded', "Started by {$officer->name} through the dashboard", $officer);
            if ($ageDays) {
                $m->forceFill(['created_at' => now()->subDays($ageDays)])->save();
            }

            return $m;
        };

        $approved = ['reviewed_by' => $manager?->id, 'reviewed_at' => now()->subDays(2), 'docs_received' => $allDocs, 'field_verified_at' => now()->subDays(4), 'field_verified_by' => $officer->id];

        // Approved with a QR issued, stand not yet delivered.
        $fresh = $make('Dhaka Fresh Mart', '5411', 'approved', $approved, 12);
        $qrs->issue($fresh, 'static', 'Main counter', null, null, null, null, null, null, $officer->id);

        // Approved, waiting for a QR.
        $make('Barisal Bakery', '5812', 'approved', $approved, 9);

        // Field verification still to do, with a visit booked for today at 11:00.
        $padma = $make('Padma Pharmacy', '5912', 'pending', ['docs_received' => $allDocs, 'submitted_at' => now()->subDays(3)], 6);
        FieldVisit::create(['merchant_id' => $padma->id, 'officer_id' => $officer->id, 'purpose' => 'field_verification', 'scheduled_at' => now()->setTime(11, 0), 'status' => 'scheduled']);

        // Documents partly collected: the trade licence is missing. Older than the follow-up limit.
        $make('Chattogram Tea House', '5812', 'pending', ['docs_received' => ['nid' => true, 'bank_proof' => true, 'shop_photo' => true], 'submitted_at' => now()->subDays(5)], 5);

        // Rejected.
        $make('Sylhet Books', '5942', 'rejected', ['reviewed_by' => $manager?->id, 'reviewed_at' => now()->subDay(), 'review_note' => 'Trade licence name does not match the NID.', 'docs_received' => $allDocs], 8);

        // Just lodged, nothing collected.
        $make('Rajshahi Textiles', '5651', 'pending', ['submitted_at' => now()->subHours(6)], 1);

        // Complete and ready to send to the manager.
        $make('Rangpur Rice Mill', '5411', 'draft', ['docs_received' => $allDocs, 'field_verified_at' => now()->subDay(), 'field_verified_by' => $officer->id, 'field_note' => 'Shop open, stock and signage match the licence.'], 2);

        // Sent back by the manager.
        $make('Comilla Cloth House', '5651', 'returned', ['docs_received' => $allDocs, 'review_note' => 'Bank account name does not match the business name.', 'reviewed_by' => $manager?->id, 'reviewed_at' => now()->subHours(20)], 4);

        TerminalRequest::create(['reference' => 'TRM-DEMO-1', 'merchant_id' => $fresh->id, 'requested_by' => $officer->id, 'type' => 'qr_stand', 'quantity' => 2, 'notes' => 'One per counter', 'status' => 'requested']);
        TerminalRequest::create(['reference' => 'TRM-DEMO-2', 'merchant_id' => $fresh->id, 'requested_by' => $officer->id, 'type' => 'soundbox', 'quantity' => 1, 'status' => 'delivered', 'handled_at' => now()->subDays(3), 'response_note' => 'Delivered with the stand']);
    }
}
