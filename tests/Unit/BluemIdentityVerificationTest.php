<?php

namespace Unit;

use Bluem\Wordpress\Identity\BluemIdentityVerification;
use PHPUnit\Framework\TestCase;
use SimpleXMLElement;

final class BluemIdentityVerificationTest extends TestCase
{
    private function accepts(string $xml, int $scenario, int $age = 18): bool
    {
        $report = new SimpleXMLElement("<IdentityReport><DateTime>2026-01-01T00:00:00.000Z</DateTime>$xml</IdentityReport>");
        return BluemIdentityVerification::accepts($report, $scenario, $age);
    }

    public function testAgeMustBeProvidedAtTheConfiguredThreshold(): void
    {
        self::assertFalse(BluemIdentityVerification::accepts(null, 1, 18));
        foreach (['', '<AgeCheckResponse>Passed</AgeCheckResponse>', '<AgeCheckResponse delivery="rejected">true</AgeCheckResponse>'] as $value) {
            self::assertFalse($this->accepts($value, 1));
        }
        self::assertFalse($this->accepts('<AgeCheckResponse>true</AgeCheckResponse>', 1, 21));
        self::assertTrue($this->accepts('<AgeCheckResponse ageOrOlder="21">1</AgeCheckResponse>', 1, 21));
    }

    public function testFullIdentificationAndAgeAreDistinct(): void
    {
        $customer = '<CustomerIDResponse>Example</CustomerIDResponse>';
        self::assertFalse($this->accepts('', 2));
        self::assertTrue($this->accepts($customer, 2));
        self::assertFalse($this->accepts($customer, 3));
        self::assertFalse($this->accepts($customer . '<BirthDateResponse>bad</BirthDateResponse>', 3));
        self::assertTrue($this->accepts($customer . '<BirthDateResponse>1980-01-01</BirthDateResponse>', 3));
    }
}
