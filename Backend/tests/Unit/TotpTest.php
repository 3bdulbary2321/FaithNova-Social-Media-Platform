<?php

namespace Tests\Unit;

use App\Support\Totp;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TotpTest extends TestCase
{
    /** RFC 6238 test secret "12345678901234567890" in base32. */
    private const RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_it_matches_the_rfc_6238_reference_code(): void
    {
        $this->assertSame('12345678901234567890', Totp::base32Decode(self::RFC_SECRET));
        $this->assertSame(self::RFC_SECRET, Totp::base32Encode('12345678901234567890'));

        // RFC 6238 gives 94287082 at T=59s for SHA1; authenticator apps show the last 6 digits.
        $this->assertSame('287082', Totp::codeAt('12345678901234567890', 1));
        $this->assertSame('081804', Totp::codeAt('12345678901234567890', intdiv(1111111109, 30)));
    }

    public function test_it_accepts_one_step_of_clock_drift_and_refuses_reused_steps(): void
    {
        Carbon::setTestNow(Carbon::createFromTimestamp(1111111109));
        $step = Totp::currentStep();
        $key = Totp::base32Decode(self::RFC_SECRET);

        $this->assertSame($step, Totp::verify(self::RFC_SECRET, Totp::codeAt($key, $step)));
        $this->assertSame($step - 1, Totp::verify(self::RFC_SECRET, Totp::codeAt($key, $step - 1)));
        $this->assertNull(Totp::verify(self::RFC_SECRET, Totp::codeAt($key, $step - 2)));
        $this->assertNull(Totp::verify(self::RFC_SECRET, Totp::codeAt($key, $step), lastUsedStep: $step));
        $this->assertNull(Totp::verify(self::RFC_SECRET, 'abc123'));
    }
}
