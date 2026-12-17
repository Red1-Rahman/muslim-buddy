<?php

namespace Tests\Unit;

use App\Services\Astronomy\Coordinates;
use App\Services\Prayer\CalculationMethod;
use App\Services\Prayer\PrayerTimes;
use DateTime;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

/**
 * Sanity test only: checks ordering and presence of times, not accuracy.
 * Accuracy tests must compare against a published timetable (see the laravel-testing skill).
 */
class PrayerTimesSmokeTest extends TestCase
{
    public function test_dhaka_times_are_in_daily_order(): void
    {
        $times = new PrayerTimes(
            new Coordinates(23.8103, 90.4125),
            new DateTime('2026-03-20', new DateTimeZone('Asia/Dhaka')),
            CalculationMethod::karachi()
        );

        $ordered = [$times->fajr, $times->sunrise, $times->dhuhr, $times->asr, $times->maghrib, $times->isha];

        for ($i = 1; $i < count($ordered); $i++) {
            $this->assertGreaterThan($ordered[$i - 1]->getTimestamp(), $ordered[$i]->getTimestamp());
        }
    }
}
