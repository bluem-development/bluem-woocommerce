<?php

namespace Unit;

use Bluem\Wordpress\Identity\BluemAgeCalculator;
use PHPUnit\Framework\TestCase;

final class BluemAgeCalculatorTest extends TestCase
{
    public function testAgeChangesOnlyOnTheBirthday(): void
    {
        $calculator = new BluemAgeCalculator();
        $now = strtotime('2026-01-01 00:00:00 UTC');

        self::assertSame(18, $calculator->calculate('2008-01-01', $now));
        self::assertSame(17, $calculator->calculate('2008-01-02', $now));
    }

    public function testItAcceptsBluemDateStrings(): void
    {
        $calculator = new BluemAgeCalculator();
        $now = strtotime('2026-01-01 00:00:00 UTC');

        foreach (['bad', '2001-02-29', '2030-01-01', ''] as $date) {
            self::assertSame(-1, $calculator->calculate($date, $now));
        }
        self::assertSame(25, $calculator->calculate('2001-01-01', $now));
    }
}
