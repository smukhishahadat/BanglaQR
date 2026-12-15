<?php

namespace Database\Seeders;

use App\Models\Dispute;
use App\Models\Merchant;
use App\Models\User;
use App\Services\BanglaQrGenerator;
use App\Services\PaymentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/** A demo customer (the person who pays) with linked accounts, a month of payments and one open dispute. */
class CustomerDemoSeeder extends Seeder
{
    public function run(PaymentService $payments, BanglaQrGenerator $generator): void
    {
        if (User::where('email', 'customer@bangla-qr.test')->exists()) {
            return;
        }

        // One transport merchant so every spending category has something to show.
        $rideOwner = User::create(['name' => 'Jahid Hasan', 'email' => 'rides@bangla-qr.test', 'phone' => '01711555010', 'password' => 'password', 'role' => User::MERCHANT]);
        $ride = $rideOwner->merchant()->create([
            'business_name' => 'Dhaka Ride Hub', 'business_type' => config('bangla_qr.mcc')['4121'], 'mcc' => '4121', 'city' => 'Dhaka',
            'phone' => $rideOwner->phone, 'status' => 'approved', 'mdr_percent' => config('bangla_qr.default_mdr'),
            'bank_name' => 'City Bank PLC', 'bank_account_name' => 'Dhaka Ride Hub', 'bank_account_no' => '1234500099',
        ]);
        $ride->qrCodes()->create(['type' => 'static', 'label' => 'Counter', 'status' => 'active', 'payload' => $generator->build($ride)]);

        $user = User::create(['name' => 'Rahim Uddin', 'email' => 'customer@bangla-qr.test', 'phone' => '01711482482', 'password' => 'password', 'role' => User::CUSTOMER]);
        $user->profile()->create(['monthly_limit' => 50000, 'per_payment_limit' => 20000, 'pin_hash' => Hash::make('1234')]);   // demo PIN: 1234

        $wallet = $user->paymentAccounts()->create(['type' => 'wallet', 'provider' => 'bKash', 'channel' => 'bkash', 'label' => 'Mobile wallet', 'holder_name' => $user->name,
            'last4' => '2482', 'is_default' => true, 'status' => 'active', 'verified_at' => now()]);
        $bankA = $user->paymentAccounts()->create(['type' => 'bank', 'provider' => 'Sonali Bank PLC', 'channel' => 'bank_app', 'label' => 'Bank account A', 'holder_name' => $user->name,
            'last4' => '4821', 'status' => 'active', 'verified_at' => now()]);
        $user->paymentAccounts()->create(['type' => 'bank', 'provider' => 'Islami Bank Bangladesh PLC', 'channel' => 'bank_app', 'label' => 'Bank account B', 'holder_name' => $user->name,
            'last4' => '7730', 'status' => 'pending']);

        $merchants = Merchant::where('status', 'approved')->get();
        if ($merchants->isEmpty()) {
            return;
        }

        $amounts = [1250, 220, 480, 2900, 640, 350, 1800, 95, 760, 410, 1150, 300];
        $back = max(0, now()->day - 1);
        $first = null;

        foreach ($amounts as $i => $amount) {
            $txn = $payments->record($merchants[$i % $merchants->count()], [
                'psp_ref' => 'TXN-'.(88400 + $i),
                'amount' => $amount,
                'channel' => $i % 3 === 0 ? 'bkash' : 'bank_app',
                'status' => $i === 3 ? 'failed' : 'success',
                'payer_name' => $user->name,
                'payer_account' => $i % 3 === 0 ? $wallet->last4 : $bankA->last4,
                'customer_id' => $user->id,
                'payment_account_id' => $i % 3 === 0 ? $wallet->id : $bankA->id,
                'paid_at' => now()->subDays($back ? $i % ($back + 1) : 0)->subMinutes(10 + $i * 37),
            ]);
            $first ??= $txn->status === 'success' ? $txn : null;
        }

        $user->savedMerchants()->syncWithoutDetaching($merchants->take(2)->pluck('id'));

        if ($first) {
            Dispute::create([
                'reference' => 'DSP-'.now()->format('ymd').'-DEMO01', 'transaction_id' => $first->id, 'user_id' => $user->id,
                'merchant_id' => $first->merchant_id, 'reason' => 'wrong_amount', 'details' => 'I was charged more than the bill.', 'status' => 'under_review',
            ]);
        }
    }
}
