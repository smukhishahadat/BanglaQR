<?php

namespace App\Support;

/** Hides most of a payer's number. 01711482482 -> 01XXX-XXX482; a bare last-four -> ••• 4821. */
class Mask
{
    public static function payer(?string $value): string
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        return match (true) {
            strlen($digits) >= 8 => substr($digits, 0, 2).'XXX-XXX'.substr($digits, -3),
            $digits !== '' => '••• '.substr($digits, -4),
            default => '—',
        };
    }
}
