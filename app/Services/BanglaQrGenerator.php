<?php

namespace App\Services;

use App\Models\Merchant;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Builds merchant-presented QR payloads following the EMVCo MPM TLV layout that
 * Bangla QR is based on (tag/length/value, CRC-16/CCITT-FALSE in tag 63).
 *
 * Static  QR (tag 01 = "11"): no amount, the payer types it in.
 * Dynamic QR (tag 01 = "12"): amount and bill reference are embedded.
 *
 * NOTE: the merchant-account template (GUI + merchant id) must be aligned with
 * the identifiers issued to your institution by Bangladesh Bank / the national
 * switch before going live. See config/bangla_qr.php.
 */
class BanglaQrGenerator
{
    public function build(Merchant $merchant, ?float $amount = null, ?string $reference = null): string
    {
        $account = $this->tlv('00', (string) config('bangla_qr.gui'))
            .$this->tlv('01', $merchant->merchant_code);

        $payload = $this->tlv('00', '01')
            .$this->tlv('01', $amount !== null ? '12' : '11')
            .$this->tlv((string) config('bangla_qr.account_tag'), $account)
            .$this->tlv('52', $merchant->mcc)
            .$this->tlv('53', (string) config('bangla_qr.currency_numeric'));

        if ($amount !== null) {
            if ($amount <= 0) {
                throw new InvalidArgumentException('Amount must be greater than zero.');
            }
            $payload .= $this->tlv('54', number_format($amount, 2, '.', ''));
        }

        $payload .= $this->tlv('58', (string) config('bangla_qr.country'))
            .$this->tlv('59', $this->clean($merchant->business_name, 25))
            .$this->tlv('60', $this->clean($merchant->city ?: 'Dhaka', 15));

        if ($reference) {
            $payload .= $this->tlv('62', $this->tlv('05', $this->clean($reference, 25)));
        }

        $payload .= '6304';

        return $payload.self::crc16($payload);
    }

    /** Decode the top-level TLV fields (and the nested 26/62 templates) of a payload. */
    public function parse(string $payload): array
    {
        $out = [];
        $i = 0;
        $len = strlen($payload);

        while ($i + 4 <= $len) {
            $tag = substr($payload, $i, 2);
            $size = (int) substr($payload, $i + 2, 2);
            $value = substr($payload, $i + 4, $size);
            $i += 4 + $size;

            $nested = $tag === (string) config('bangla_qr.account_tag') || $tag === '62';
            $out[$tag] = $nested ? $this->parse($value) : $value;
        }

        return $out;
    }

    public function isValid(string $payload): bool
    {
        if (strlen($payload) < 8 || substr($payload, -8, 4) !== '6304') {
            return false;
        }

        return self::crc16(substr($payload, 0, -4)) === substr($payload, -4);
    }

    public function svg(string $payload, int $size = 320): string
    {
        $renderer = new ImageRenderer(new RendererStyle($size, 2), new SvgImageBackEnd());

        return (new Writer($renderer))->writeString($payload);
    }

    public static function crc16(string $data): string
    {
        $crc = 0xFFFF;

        for ($i = 0, $n = strlen($data); $i < $n; $i++) {
            $crc ^= ord($data[$i]) << 8;
            for ($bit = 0; $bit < 8; $bit++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }

    private function tlv(string $tag, string $value): string
    {
        if (strlen($value) > 99) {
            throw new InvalidArgumentException("QR field {$tag} is longer than 99 characters.");
        }

        return $tag.str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT).$value;
    }

    /** EMV fields are length-counted in bytes; keep them ASCII (Bangla names go in tag 64 in a full build). */
    private function clean(string $value, int $max): string
    {
        $ascii = Str::of(Str::ascii($value))->replaceMatches('/[^\x20-\x7E]/', '')->trim()->toString();

        return substr($ascii !== '' ? $ascii : 'MERCHANT', 0, $max);
    }
}
