<?php

namespace Database\Seeders;

use App\Models\Refund;
use App\Models\Settlement;
use App\Models\Transaction;
use App\Models\User;
use App\Services\RefundService;
use Illuminate\Database\Seeder;

/** Adds the accounts manager plus refunds in every state and settlements awaiting action. Safe on an existing install. */
class AccountsDemoSeeder extends Seeder
{
    public function run(RefundService $refunds): void
    {
        if (User::where('email', 'accounts@bangla-qr.test')->exists()) {
            return;
        }

        $accounts = User::create(['name' => 'Farhana Accounts', 'email' => 'accounts@bangla-qr.test', 'phone' => '01700000005', 'password' => 'password', 'role' => User::ACCOUNTS]);

        $txns = Transaction::with('merchant.user')->successful()->whereNull('settlement_id')
            ->where('paid_at', '>=', now()->subDays(20))->latest('paid_at')->take(8)->get();

        // [txn index, fraction refunded, stage]
        $plan = [[0, 1.0, 'requested'], [1, 0.5, 'requested'], [2, 1.0, 'approved'], [3, 0.5, 'refunded'], [4, 1.0, 'rejected']];
        $reasons = ['Customer returned the item', 'Paid twice by mistake', 'Wrong amount entered at the counter', 'Order cancelled', 'Service not delivered'];

        foreach ($plan as $i => [$idx, $fraction, $stage]) {
            $txn = $txns[$idx] ?? null;
            if (! $txn) {
                continue;
            }

            $refund = $refunds->request($txn, round((float) $txn->amount * $fraction, 2), $reasons[$i], $txn->merchant->user, 'merchant');

            match ($stage) {
                'approved' => $refunds->decide($refund, 'approve', $accounts, 'Verified with the merchant'),
                'refunded' => $refunds->complete($refunds->decide($refund, 'approve', $accounts, null), 'PSPRF'.random_int(100000, 999999), $accounts),
                'rejected' => $refunds->decide($refund, 'reject', $accounts, 'Outside the refund policy'),
                default => null,
            };
        }

        // Settlements waiting for action: one approved (ready to pay), one on hold.
        $pending = Settlement::where('status', Settlement::PENDING)->orderBy('id')->get();
        $pending->get(0)?->update(['status' => Settlement::APPROVED, 'approved_by' => $accounts->id, 'approved_at' => now()->subHours(2)]);
        $pending->get(1)?->update(['status' => Settlement::HELD, 'hold_reason' => 'Bank account name does not match the trade licence']);
    }
}
