<?php

declare(strict_types=1);

namespace Tito10047\Calendar\Tests;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Tito10047\Calendar\Calendar;
use Tito10047\Calendar\DataLoader\ArrayDataLoader;
use Tito10047\Calendar\Enum\CalendarType;
use Tito10047\Calendar\Enum\DayName;

class CalendarTodayTest extends TestCase
{
    private string $defaultTimeZone;

    protected function setUp(): void
    {
        $this->defaultTimeZone = date_default_timezone_get();
        date_default_timezone_set('UTC');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->defaultTimeZone);
    }

    /** @return list<string> Y-m-d of every cell marked as today */
    private function todayCells(Calendar $calendar): array
    {
        $cells = [];
        foreach ($calendar->getDaysTable() as $week) {
            foreach ($week as $day) {
                if ($day->today) {
                    $cells[] = $day->date->format('Y-m-d');
                }
            }
        }
        return $cells;
    }

    public function testWithTodayMarksTheGivenDay(): void
    {
        $calendar = Calendar::forMonth(2024, 11)->withToday(new DateTimeImmutable('2024-11-13 15:00'));

        $this->assertSame(['2024-11-13'], $this->todayCells($calendar));
    }

    public function testWithTodayUsesTheTimeZoneOfTheDate(): void
    {
        // 2026-12-31 23:30 UTC is already 1 January 2027 in Bratislava.
        $now = (new DateTimeImmutable('2026-12-31 23:30', new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('Europe/Bratislava'));

        $calendar = Calendar::forMonth(2027, 1)->withToday($now);

        $this->assertSame(['2027-01-01'], $this->todayCells($calendar));
    }

    public function testWithTodayAcceptsAClock(): void
    {
        $calendar = Calendar::forMonth(2024, 11)->withToday(new FrozenClock('2024-11-20 08:00'));

        $this->assertSame(['2024-11-20'], $this->todayCells($calendar));
        $this->assertSame('2024-11-20', $calendar->getToday()->format('Y-m-d'));
    }

    public function testClockIsAskedOnEveryGrid(): void
    {
        $clock    = new FrozenClock('2024-11-20 08:00');
        $calendar = Calendar::forMonth(2024, 11)->withToday($clock);
        $this->assertSame(['2024-11-20'], $this->todayCells($calendar));

        $clock->set('2024-11-21 08:00');

        $this->assertSame(['2024-11-21'], $this->todayCells($calendar));
    }

    public function testTodayOutsideTheGridMarksNoCell(): void
    {
        $calendar = Calendar::forMonth(2024, 11)->withToday(new DateTimeImmutable('2025-03-10'));

        $this->assertSame([], $this->todayCells($calendar));
    }

    public function testWithTodayIsImmutable(): void
    {
        $original = Calendar::forMonth(2024, 11);
        $original->withToday(new DateTimeImmutable('2024-11-13'));

        $this->assertNotContains('2024-11-13', $this->todayCells($original));
    }

    public function testTodaySurvivesEveryCopy(): void
    {
        $today    = new DateTimeImmutable('2024-12-04');
        $calendar = Calendar::forMonth(2024, 11)->withToday($today);

        $copies = [
            'nextPeriod'        => $calendar->nextPeriod(),
            'prevPeriod'        => $calendar->prevPeriod()->nextPeriod()->nextPeriod(),
            'withDate'          => $calendar->withDate(new DateTimeImmutable('2024-12-01')),
            'disableDays'       => $calendar->disableDays(new DateTimeImmutable('2024-11-05'))->nextPeriod(),
            'enableDays'        => $calendar->enableDays(new DateTimeImmutable('2024-11-05'))->nextPeriod(),
            'disableDaysByName' => $calendar->disableDaysByName(DayName::Sunday)->nextPeriod(),
            'setDataLoader'     => $calendar->setDataLoader(new ArrayDataLoader([]))->nextPeriod(),
        ];

        foreach ($copies as $method => $copy) {
            $this->assertSame(['2024-12-04'], $this->todayCells($copy), $method);
        }
    }

    public function testForTodayWithDateUsesItsMonthAndMarksIt(): void
    {
        $now = (new DateTimeImmutable('2026-12-31 23:30', new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('Europe/Bratislava'));

        $calendar = Calendar::forToday(today: $now);

        $this->assertSame('2027-01-01', $calendar->getDate()->format('Y-m-d'));
        $this->assertSame('UTC', $calendar->getDate()->getTimezone()->getName());
        $this->assertSame(['2027-01-01'], $this->todayCells($calendar));
    }

    public function testForTodayWithClockAndWeeklyType(): void
    {
        $calendar = Calendar::forToday(CalendarType::Weekly, today: new FrozenClock('2024-11-13 10:00'));

        $range = $calendar->getDateRange();
        $this->assertSame('2024-11-11', $range['from']->format('Y-m-d'));
        $this->assertSame('2024-11-17', $range['to']->format('Y-m-d'));
        $this->assertSame(['2024-11-13'], $this->todayCells($calendar));
    }

    public function testWithoutTodayFallsBackToTheServerClock(): void
    {
        $today = new DateTimeImmutable('today');

        $this->assertSame([$today->format('Y-m-d')], $this->todayCells(Calendar::forToday()));
        $this->assertSame($today->format('Y-m-d'), Calendar::forToday()->getToday()->format('Y-m-d'));
    }
}
