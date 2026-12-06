<?php

namespace Tests\Unit;

use App\Models\Merchant;
use App\Services\BanglaQrGenerator;
use Tests\TestCase;

class BanglaQrGeneratorTest extends TestCase
{
    private function merchant(): Merchant
    {
        return new Merchant([
            'merchant_code' => 'BQ12345678', 'business_name' => 'Panshi Fresh Grocery',
            'mcc' => '5411', 'city' => 'Dhaka',
        ]);
    }

    public function test_crc16_matches_ccitt_false_check_value(): void
    {
        $this->assertSame('29B1', BanglaQrGenerator::crc16('123456789'));
    }

    public function test_static_payload_is_valid_and_has_no_amount(): void
    {
        $g = new BanglaQrGenerator();
        $payload = $g->build($this->merchant());
        $f = $g->parse($payload);

        $this->assertTrue($g->isValid($payload));
        $this->assertSame('11', $f['01']);
        $this->assertSame('BQ12345678', $f[26]['01']);
        $this->assertSame('050', $f['53']);
        $this->assertSame('BD', $f['58']);
        $this->assertArrayNotHasKey('54', $f);
    }

    public function test_dynamic_payload_carries_amount_and_reference(): void
    {
        $g = new BanglaQrGenerator();
        $payload = $g->build($this->merchant(), 250.0, 'INV123');
        $f = $g->parse($payload);

        $this->assertTrue($g->isValid($payload));
        $this->assertSame('12', $f['01']);
        $this->assertSame('250.00', $f['54']);
        $this->assertSame('INV123', $f['62']['05']);
    }

    public function test_tampering_breaks_the_checksum(): void
    {
        $g = new BanglaQrGenerator();
        $payload = $g->build($this->merchant(), 250.0, 'INV123');

        $this->assertFalse($g->isValid(str_replace('250.00', '950.00', $payload)));
    }

    public function test_svg_is_rendered(): void
    {
        $g = new BanglaQrGenerator();

        $this->assertStringContainsString('<svg', $g->svg($g->build($this->merchant())));
    }
}
