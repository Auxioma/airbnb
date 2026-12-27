<?php

namespace App\Tests\Payment;

use App\Payment\StripeClient;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class StripeClientTest extends TestCase
{
    #[TestWith([12050, 2, 'EUR', 12050])]
    #[TestWith([15000, 0, 'JPY', 15000])]
    #[TestWith([15000, 0, 'HUF', 1500000])]
    #[TestWith([1500000, 2, 'HUF', 1500000])]
    #[TestWith([5, 0, 'ISK', 500])]
    public function testAmountIsInTheUnitsOfStripe(int $amountMinor, int $minorUnit, string $currency, int $expected): void
    {
        $this->assertSame($expected, StripeClient::toAmount($amountMinor, $minorUnit, $currency));
    }

    public function testCurrencyRefusedByStripeIsNotSupported(): void
    {
        $this->assertTrue(StripeClient::supports('CHF'));
        $this->assertFalse(StripeClient::supports('TND'));
        $this->assertFalse(StripeClient::supports(''));
    }
}
