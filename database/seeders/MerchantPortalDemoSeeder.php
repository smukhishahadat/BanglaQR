<?php

namespace Database\Seeders;

use App\Models\QrCode;
use App\Models\User;
use App\Services\BanglaQrGenerator;
use App\Services\PaymentService;
use Illuminate\Database\Seeder;

/** Outlets, counters and a day of hourly sales for the demo merchant, so the merchant dashboard has something to show. */
class MerchantPortalDemoSeeder extends Seeder
{
    public function run(PaymentService $payments, BanglaQrGenerator $generator): void
    {
        $merchant = User::where('email', 'merchant@bangla-qr.test')->first()?->merchant;

        if (! $merchant || $merchant->outlets()->exists()) {
            return;
        }

        $merchant->update(['bank_account_no' => $merchant->bank_account_no ?: '1000234821']);

        $mirpur = $merchant->outlets()->create(['name' => 'Mirpur 10', 'address' => 'Section 10, Mirpur, Dhaka']);
        $gulshan = $merchant->outlets()->create(['name' => 'Gulshan 1', 'address' => 'Gulshan Avenue, Dhaka']);

        $counters = [
            $merchant->cashiers()->create(['outlet_id' => $mirpur->id, 'name' => 'Karim', 'counter' => 'Counter 1', 'phone' => '01711000101']),
            $merchant->cashiers()->create(['outlet_id' => $mirpur->id, 'name' => 'Rubina', 'counter' => 'Counter 2', 'phone' => '01711000102']),
            $merchant->cashiers()->create(['outlet_id' => $gulshan->id, 'name' => 'Sajid', 'counter' => 'Counter 1', 'phone' => '01711000103']),
        ];

        // One static QR per counter; attach the existing counter QR to the first so it keeps working.
        $qrs = [];
        foreach ($counters as $i => $c) {
            $qr = $i === 0 ? $merchant->qrCodes()->where('type', 'static')->orderBy('id')->first() : null;
            if ($qr) {
                $qr->update(['outlet_id' => $c->outlet_id, 'cashier_id' => $c->id]);
            } else {
                $qr = $merchant->qrCodes()->create([
                    'type' => 'static', 'label' => $c->outlet->name.' · '.$c->counter, 'status' => QrCode::ACTIVE,
                    'outlet_id' => $c->outlet_id, 'cashier_id' => $c->id, 'payload' => $generator->build($merchant),
                ]);
            }
            $qrs[] = $qr;
        }

        // Today's payments, hour by hour up to now, peaking after lunch.
        $weights = [9 => 2, 10 => 3, 11 => 4, 12 => 3, 13 => 5, 14 => 7, 15 => 6, 16 => 4, 17 => 3];
        $n = 0;
        foreach ($weights as $hour => $count) {
            for ($i = 0; $i < $count; $i++) {
                $when = now()->setTime($hour, random_int(0, 59));
                if ($when->isFuture()) {
                    continue;
                }
                $qr = $qrs[$n % count($qrs)];
                $payments->record($merchant, [
                    'psp_ref' => 'TXN-'.(91000 + $n),
                    'amount' => [220, 480, 760, 1250, 2900, 350][$n % 6],
                    'channel' => ['bkash', 'nagad', 'bank_app', 'rocket'][$n % 4],
                    'status' => $n % 11 === 7 ? 'failed' : 'success',
                    'payer_account' => '01'.random_int(300000000, 999999999),
                    'qr_code_id' => $qr->id,
                    'paid_at' => $when,
                ]);
                $n++;
            }
        }

        // Yesterday, so "vs yesterday" has something to compare with.
        foreach ([600, 1400, 900, 2200] as $i => $amount) {
            $payments->record($merchant, [
                'psp_ref' => 'TXN-'.(90900 + $i), 'amount' => $amount, 'channel' => 'bkash', 'status' => 'success',
                'payer_account' => '01'.random_int(300000000, 999999999), 'qr_code_id' => $qrs[0]->id,
                'paid_at' => now()->subDay()->setTime(10 + $i, 15),
            ]);
        }
    }
}
