<?php

namespace Bluem\Wordpress\Identity;

use SimpleXMLElement;

final class BluemIdentityVerification
{
    public static function accepts(?SimpleXMLElement $report, int $scenario, int $minimum): bool
    {
        if ($report === null || trim((string) $report->DateTime) === '') {
            return false;
        }

        if ($scenario === 0) {
            foreach ($report->children() as $field) {
                if (str_ends_with($field->getName(), 'Response') && self::provided($field)) {
                    return true;
                }
            }
            return false;
        }

        if ($scenario === 1) {
            $age = $report->AgeCheckResponse;
            return $minimum > 0 && $minimum <= 99 && self::provided($age)
                && (string) ($age['ageOrOlder'] ?? '18') === (string) $minimum
                && in_array((string) $age, ['true', '1'], true);
        }

        if (!self::provided($report->CustomerIDResponse)) {
            return false;
        }

        return $scenario === 2 || ($scenario === 3 && $minimum > 0
            && self::provided($report->BirthDateResponse)
            && (new BluemAgeCalculator())->calculate($report->BirthDateResponse) >= $minimum);
    }

    private static function provided(SimpleXMLElement $field): bool
    {
        return count($field) === 1 && (string) ($field['delivery'] ?? 'provided') === 'provided'
            && trim(strip_tags((string) $field->asXML())) !== '';
    }
}
