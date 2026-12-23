<?php

namespace Tests\Feature;

use App\Support\Format;
use App\Support\Money;
use InvalidArgumentException;
use Tests\TestCase;

class FormatTest extends TestCase
{
    public function test_money_parsing_and_formatting(): void
    {
        $this->assertSame(90000, Money::toKopecks('900'));
        $this->assertSame(125050, Money::toKopecks('1250.50'));
        $this->assertSame(29, Money::toKopecks('0.29'));
        $this->assertSame(1000000000, Money::toKopecks('10000000'));
        $this->assertSame(0, Money::toKopecks(null));

        $this->assertSame('1 250,50 ₽', Format::money(125050));
        $this->assertSame('−4 000 ₽', Format::money(-400000));
        $this->assertSame('23,3 %', Format::margin(23.33));
        $this->assertSame('−40,0 %', Format::margin(-40.0));
        $this->assertSame('нет данных', Format::margin(null));
        $this->assertSame('07.12.2026', Format::day('2026-12-07'));
    }

    public function test_invalid_money_string_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::toKopecks('12,50');
    }
}
