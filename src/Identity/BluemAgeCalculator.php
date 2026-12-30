<?php

namespace Bluem\Wordpress\Identity;

use DateTimeImmutable;
use DateTimeZone;

final class BluemAgeCalculator
{
    public function calculate($birthday, ?int $nowTimestamp = null): int
    {
        $utc = new DateTimeZone('UTC');
        $value = (string) $birthday;
        if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value)) {
            return -1;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $utc);
        $today = new DateTimeImmutable('@' . ($nowTimestamp ?? time()));

        if (!$date || $date->format('Y-m-d') !== $value || $date > $today || $date->format('Y') === '0000') {
            return -1;
        }

        return $date->diff($today)->y;
    }
}
