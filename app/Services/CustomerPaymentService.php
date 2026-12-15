<?php

namespace App\Services;

use App\Models\Merchant;
use App\Models\PaymentAccount;
use App\Models\QrCode;
use App\Models\Transaction;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Pays a merchant from a customer's linked account, enforcing PIN, pause, per-payment and monthly limits.
 *
 * NOTE: this records the payment the way the switch would notify us. It does not move real money; a production
 * deployment would call the wallet or bank here and only record the payment once the issuer confirms it.
 */
class CustomerPaymentService
{
    public function __construct(private readonly PaymentService $payments)
    {
    }

    public function pay(User $user, PaymentAccount $account, Merchant $merchant, ?QrCode $qr, float $amount, string $pin): Transaction
    {
        $this->verifyPin($user, $pin);

        $amount = $qr && $qr->amount !== null ? (float) $qr->amount : round($amount, 2);

        return DB::transaction(function () use ($user, $account, $merchant, $qr, $amount) {
            $profile = $user->profile()->lockForUpdate()->firstOrFail();

            if ((int) $account->user_id !== $user->id || ! $account->isActive()) {
                throw new DomainException('Choose one of your verified accounts to pay from.');
            }
            if ($amount < 1) {
                throw new DomainException('Enter an amount of at least ৳1.');
            }
            if ($amount > (float) $profile->per_payment_limit + 0.001) {
                throw new DomainException('This is above your per-payment limit of ৳'.number_format((float) $profile->per_payment_limit).'. You can change it under Limits & Security.');
            }

            $spent = $this->spentThisMonth($user);
            if ($spent + $amount > (float) $profile->monthly_limit + 0.001) {
                $left = max(0, (float) $profile->monthly_limit - $spent);
                throw new DomainException('This would take you over your monthly limit of ৳'.number_format((float) $profile->monthly_limit).'. You have ৳'.number_format($left, 2).' left this month.');
            }

            return $this->payments->record($merchant, [
                'psp_ref' => $this->newReference(),
                'amount' => $amount,
                'channel' => $account->channel,
                'status' => Transaction::SUCCESS,
                'qr_reference' => $qr?->type === QrCode::TYPE_DYNAMIC ? $qr->reference : null,
                'qr_code_id' => $qr?->id,
                'payer_name' => $user->name,
                'payer_account' => $account->last4,
                'customer_id' => $user->id,
                'payment_account_id' => $account->id,
            ]);
        });
    }

    public function spentThisMonth(User $user): float
    {
        return (float) Transaction::successful()->where('customer_id', $user->id)->where('paid_at', '>=', now()->startOfMonth())->sum('amount');
    }

    /** Before paying: payments must not be paused, and the PIN must be right. */
    public function verifyPin(User $user, string $pin): void
    {
        if ($user->profile?->payments_paused) {
            throw new DomainException('Payments are paused on your account. Resume them under Limits & Security.');
        }

        $this->checkPin($user, $pin);
    }

    /** Checks the PIN and keeps the failed-attempt counter. Runs outside any payment transaction so the counter survives a failure. */
    public function checkPin(User $user, string $pin): void
    {
        $profile = $user->profile;

        if (! $profile || ! $profile->hasPin()) {
            throw new DomainException('Set a payment PIN under Limits & Security before you pay.');
        }
        if ($profile->pin_locked_until?->isFuture()) {
            $mins = max(1, (int) ceil(now()->diffInSeconds($profile->pin_locked_until, false) / 60));
            throw new DomainException("Too many wrong PINs. Try again in {$mins} minute".($mins === 1 ? '' : 's').'.');
        }

        if (Hash::check($pin, $profile->pin_hash)) {
            if ($profile->pin_attempts > 0 || $profile->pin_locked_until) {
                $profile->update(['pin_attempts' => 0, 'pin_locked_until' => null]);
            }

            return;
        }

        $attempts = $profile->pin_attempts + 1;
        $max = (int) config('bangla_qr.customer.pin_max_attempts');
        $locked = $attempts >= $max;

        $profile->update([
            'pin_attempts' => $locked ? 0 : $attempts,
            'pin_locked_until' => $locked ? now()->addMinutes((int) config('bangla_qr.customer.pin_lock_minutes')) : null,
        ]);

        throw new DomainException($locked
            ? 'Too many wrong PINs. Payments are locked for '.config('bangla_qr.customer.pin_lock_minutes').' minutes.'
            : 'That PIN is not right. '.($max - $attempts).' attempt'.($max - $attempts === 1 ? '' : 's').' left.');
    }

    private function newReference(): string
    {
        do {
            $ref = 'TXN-'.random_int(10000000, 99999999);
        } while (Transaction::where('psp_ref', $ref)->exists());

        return $ref;
    }
}
