<?php

namespace Tests\Unit;

use App\Support\Phone;
use PHPUnit\Framework\TestCase;

class PhoneTest extends TestCase
{
    public function test_valid_numbers_normalize(): void
    {
        foreach (['01012345678', '+201012345678', '00201012345678', '٠١٠١٢٣٤٥٦٧٨', '010 1234-5678', '1012345678', '201012345678', '(010) 1234.5678'] as $raw) {
            $this->assertSame('01012345678', Phone::normalize($raw), $raw);
        }
    }

    public function test_invalid_numbers_return_null(): void
    {
        foreach (['01312345678', '0101234567', 'abc', ''] as $raw) {
            $this->assertNull(Phone::normalize($raw), $raw);
        }
    }

    public function test_whatsapp_number(): void
    {
        $this->assertSame('201012345678', Phone::whatsapp('01012345678'));
    }
}
