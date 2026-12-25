<?php

namespace Tests\Unit;

use App\Models\Currency;
use Tests\TestCase;

class CurrencyUnitsTest extends TestCase
{
    public function test_exponents_by_currency_kind(): void
    {
        $this->assertEquals(2, Currency::exponent('USD'));
        $this->assertEquals(2, Currency::exponent('EUR'));
        $this->assertEquals(2, Currency::exponent('EGP'));
        $this->assertEquals(0, Currency::exponent('JPY'));
        $this->assertEquals(0, Currency::exponent('KRW'));
        $this->assertEquals(0, Currency::exponent('ISK'));
        $this->assertEquals(3, Currency::exponent('KWD'));
        $this->assertEquals(3, Currency::exponent('BHD'));
        $this->assertEquals(3, Currency::exponent('OMR'));
        // Case-insensitive.
        $this->assertEquals(3, Currency::exponent('kwd'));
        $this->assertEquals(2, Currency::exponent('usd'));
    }

    public function test_gateway_units_use_minor_unit_multiplier(): void
    {
        $this->assertEquals(10000, Currency::gatewayUnits(100, 'USD'));
        $this->assertEquals(1050, Currency::gatewayUnits(10.50, 'USD'));
        $this->assertEquals(100, Currency::gatewayUnits(100, 'JPY'));
        $this->assertEquals(10500, Currency::gatewayUnits(10.5, 'KWD'));
        $this->assertEquals(1, Currency::gatewayUnits(0.001, 'KWD'));
    }

    public function test_gateway_value_formats_with_exponent_decimals(): void
    {
        $this->assertEquals('100.00', Currency::gatewayValue(100, 'USD'));
        $this->assertEquals('100', Currency::gatewayValue(100, 'JPY'));
        $this->assertEquals('10.500', Currency::gatewayValue(10.5, 'KWD'));
        $this->assertEquals('10.50', Currency::gatewayValue(10.5, 'USD'));
    }
}
