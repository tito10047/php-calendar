<?php

declare(strict_types=1);

namespace Tito10047\Calendar;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use Tito10047\Calendar\DataLoader\ArrayDataLoader;
use Tito10047\Calendar\DataLoader\DateRangeGenerator;
use Tito10047\Calendar\Enum\CalendarType;
use Tito10047\Calendar\Enum\DayName;
use Tito10047\Calendar\Enum\WeekStart;
use Tito10047\Calendar\Interface\CalendarInterface;
use Tito10047\Calendar\Interface\DayDataLoaderInterface;
use Tito10047\Calendar\Interface\DaysGeneratorInterface;

final class Calendar implements CalendarInterface
{
    /** @var non-empty-list<DateTimeImmutable> */
    private array $days;

    /**
     * @param array<string, DateTimeImmutable> $disabledDays    Date-specific disabled dates (Y-m-d keys)
     * @param list<DayName>                    $disabledDayNames Structural weekday pattern (e.g. weekends)
     * @param array<string, DateTimeImmutable> $enabledDays     Exception overrides for disabledDayNames (Y-m-d keys)
     * @param DateTimeImmutable|ClockInterface|null $today       Source of "today"; null = server clock and default time zone
     */
    public function __construct(
        private readonly DateTimeImmutable $date,
        private readonly DaysGeneratorInterface $daysGenerator = CalendarType::Monthly,
        private readonly WeekStart $startDay = WeekStart::Monday,
        private readonly array $disabledDays = [],
        private readonly array $disabledDayNames = [],
        private readonly array $enabledDays = [],
        private ?DayDataLoaderInterface $dataLoader = null,
        private readonly DateTimeImmutable|ClockInterface|null $today = null,
    ) {
        $days = $this->daysGenerator->getDays($this->date, $this->startDay);
        if (count($days) === 0) {
            throw new \InvalidArgumentException('Day generator returned no days');
        }
        $this->days = $days;
    }

    // -------------------------------------------------------------------------
    // Named constructors
    // -------------------------------------------------------------------------

    public static function forMonth(int $year, int $month, WeekStart $startDay = WeekStart::Monday): self
    {
        return new self(
            date: new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month)),
            daysGenerator: CalendarType::Monthly,
            startDay: $startDay,
        );
    }

    public static function forWeek(DateTimeImmutable $date, WeekStart $startDay = WeekStart::Monday): self
    {
        return new self(
            date: $date,
            daysGenerator: CalendarType::Weekly,
            startDay: $startDay,
        );
    }

    /**
     * Calendar around "today". Pass a date or a PSR-20 clock to decide which day that is
     * (the user's time zone, a frozen clock in tests); it also marks the Day::$today cell.
     */
    public static function forToday(
        DaysGeneratorInterface $type = CalendarType::Monthly,
        WeekStart $startDay = WeekStart::Monday,
        DateTimeImmutable|ClockInterface|null $today = null,
    ): self {
        $date = $today === null
            ? new DateTimeImmutable('today')
            // Same calendar day, but in the default time zone like forMonth()
            : new DateTimeImmutable(self::resolveToday($today)->format('Y-m-d'));

        return new self(
            date: $date,
            daysGenerator: $type,
            startDay: $startDay,
            today: $today,
        );
    }

    /** Arbitrary date range — not constrained to a month or week boundary. */
    public static function fromDateRange(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        WeekStart $startDay = WeekStart::Monday,
    ): self {
        return new self(
            date: $from,
            daysGenerator: new DateRangeGenerator($from, $to),
            startDay: $startDay,
        );
    }

    /**
     * Reconstruct a Calendar from a serialisable CalendarConfig.
     * Optionally pass pre-loaded day data (e.g. from cache) as a Y-m-d keyed array.
     *
     * @param array<string, array<mixed>> $data Per-day data keyed by 'Y-m-d'
     */
    public static function fromConfig(CalendarConfig $config, array $data = []): self
    {
        $disabledDays = [];
        foreach ($config->getDisabledDayKeys() as $key) {
            $disabledDays[$key] = new DateTimeImmutable($key);
        }

        $enabledDays = [];
        foreach ($config->getEnabledDayKeys() as $key) {
            $enabledDays[$key] = new DateTimeImmutable($key);
        }

        $calendar = new self(
            date: $config->date,
            daysGenerator: $config->type,
            startDay: $config->startDay,
            disabledDays: $disabledDays,
            disabledDayNames: array_values($config->disabledDayNames),
            enabledDays: $enabledDays,
        );

        if ($data !== []) {
            $calendar = $calendar->setDataLoader(new ArrayDataLoader($data));
        }

        return $calendar;
    }

    // -------------------------------------------------------------------------
    // Accessors
    // -------------------------------------------------------------------------

    public function getDate(): DateTimeImmutable
    {
        return $this->date;
    }

    /**
     * @return array{from: DateTimeImmutable, to: DateTimeImmutable}
     */
    public function getDateRange(): array
    {
        return [
            'from' => $this->days[0],
            'to'   => $this->days[array_key_last($this->days)],
        ];
    }

    /**
     * The day marked as Day::$today, in the time zone of the date or clock given to withToday().
     */
    public function getToday(): DateTimeImmutable
    {
        return self::resolveToday($this->today);
    }

    public function getStartDay(): WeekStart
    {
        return $this->startDay;
    }

    /** @return list<DateTimeImmutable> Date-specific disabled dates only. */
    public function getDisabledDays(): array
    {
        return array_values($this->disabledDays);
    }

    /** @return list<DayName> Structural weekday pattern (e.g. [Saturday, Sunday]). */
    public function getDisabledDayNames(): array
    {
        return $this->disabledDayNames;
    }

    /** @return list<DateTimeImmutable> Dates that override a disabledDayNames rule. */
    public function getEnabledDays(): array
    {
        return array_values($this->enabledDays);
    }

    public function isDayDisabled(\DateTimeImmutable|Day $day): bool
    {
        if ($day instanceof Day) {
            $day = $day->date;
        }
        return !$this->resolveEnabled($day);
    }

    public function isFirstDay(\DateTimeInterface|Day $day): bool
    {
        if ($day instanceof Day) {
            $day = $day->date;
        }
        return $this->date->modify('first day of this month')->format('Y-m-d') === $day->format('Y-m-d');
    }

    public function isLastDay(\DateTimeInterface|Day $day): bool
    {
        if ($day instanceof Day) {
            $day = $day->date;
        }
        return $this->date->modify('last day of this month')->format('Y-m-d') === $day->format('Y-m-d');
    }

    // -------------------------------------------------------------------------
    // Immutable mutations — date navigation
    // -------------------------------------------------------------------------

    /**
     * Return a new instance for a different reference date, preserving all settings
     * (generator, startDay, all disable/enable lists, dataLoader).
     */
    public function withDate(DateTimeImmutable $date): self
    {
        return new self(
            date: $date,
            daysGenerator: $this->daysGenerator,
            startDay: $this->startDay,
            disabledDays: $this->disabledDays,
            disabledDayNames: $this->disabledDayNames,
            enabledDays: $this->enabledDays,
            dataLoader: $this->dataLoader,
            today: $this->today,
        );
    }

    /**
     * Return a new instance that marks the given day as today, preserving all settings.
     * A date is fixed; a clock is asked on every getDaysTable() call. The calendar day is
     * taken in the date's (or clock's) own time zone, so convert it to the user's zone first.
     */
    public function withToday(DateTimeImmutable|ClockInterface $today): self
    {
        return new self(
            date: $this->date,
            daysGenerator: $this->daysGenerator,
            startDay: $this->startDay,
            disabledDays: $this->disabledDays,
            disabledDayNames: $this->disabledDayNames,
            enabledDays: $this->enabledDays,
            dataLoader: $this->dataLoader,
            today: $today,
        );
    }

    /**
     * Advance one period (month for Monthly, week for Weekly/WorkWeek).
     * Structural disabledDayNames are preserved; date-specific disabledDays and
     * enabledDays are reset because they belong to the current period.
     */
    public function nextPeriod(): self
    {
        $date = $this->date->add($this->daysGenerator->getNavigationStep());
        if ($this->daysGenerator->hasGhostDays()) {
            $date = $date->modify('first day of this month');
        }
        return new self(
            date: $date,
            daysGenerator: $this->daysGenerator,
            startDay: $this->startDay,
            disabledDays: [],
            disabledDayNames: $this->disabledDayNames,
            enabledDays: [],
            dataLoader: $this->dataLoader,
            today: $this->today,
        );
    }

    /**
     * Retreat one period. Same reset semantics as nextPeriod().
     */
    public function prevPeriod(): self
    {
        $date = $this->date->sub($this->daysGenerator->getNavigationStep());
        if ($this->daysGenerator->hasGhostDays()) {
            $date = $date->modify('first day of this month');
        }
        return new self(
            date: $date,
            daysGenerator: $this->daysGenerator,
            startDay: $this->startDay,
            disabledDays: [],
            disabledDayNames: $this->disabledDayNames,
            enabledDays: [],
            dataLoader: $this->dataLoader,
            today: $this->today,
        );
    }

    // -------------------------------------------------------------------------
    // Immutable mutations — disable / enable
    // -------------------------------------------------------------------------

    public function disableDays(DateTimeImmutable ...$days): self
    {
        $disabledDays = $this->disabledDays;
        $enabledDays  = $this->enabledDays;
        foreach ($days as $day) {
            $key = $day->format('Y-m-d');
            $disabledDays[$key] = $day;
            unset($enabledDays[$key]); // explicit disable wins over exception
        }
        return new self(
            date: $this->date,
            daysGenerator: $this->daysGenerator,
            startDay: $this->startDay,
            disabledDays: $disabledDays,
            disabledDayNames: $this->disabledDayNames,
            enabledDays: $enabledDays,
            dataLoader: $this->dataLoader,
            today: $this->today,
        );
    }

    /**
     * Re-enable specific dates.
     * If the date was in the date-specific disabled list it is removed from there.
     * If it would be disabled by a disabledDayNames rule, it is added to enabledDays
     * so it shows as enabled regardless of the weekday pattern.
     */
    public function enableDays(DateTimeImmutable ...$days): self
    {
        $disabledDays = $this->disabledDays;
        $enabledDays  = $this->enabledDays;
        foreach ($days as $day) {
            $key = $day->format('Y-m-d');
            unset($disabledDays[$key]);
            $enabledDays[$key] = $day;
        }
        return new self(
            date: $this->date,
            daysGenerator: $this->daysGenerator,
            startDay: $this->startDay,
            disabledDays: $disabledDays,
            disabledDayNames: $this->disabledDayNames,
            enabledDays: $enabledDays,
            dataLoader: $this->dataLoader,
            today: $this->today,
        );
    }

    /**
     * Disable all days matching the given weekday names for every period.
     * Stored as a structural rule (DayName[]), not as concrete dates, so it
     * survives nextPeriod() / prevPeriod() navigation automatically.
     */
    public function disableDaysByName(DayName ...$daysToDisable): self
    {
        $names = $this->disabledDayNames;
        foreach ($daysToDisable as $name) {
            if (!in_array($name, $names, true)) {
                $names[] = $name;
            }
        }
        return new self(
            date: $this->date,
            daysGenerator: $this->daysGenerator,
            startDay: $this->startDay,
            disabledDays: $this->disabledDays,
            disabledDayNames: $names,
            enabledDays: $this->enabledDays,
            dataLoader: $this->dataLoader,
            today: $this->today,
        );
    }

    public function disableDaysRange(?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): self
    {
        $from    = ($from ?? $this->days[0])->setTime(0, 0, 0);
        $to      = ($to ?? $this->days[array_key_last($this->days)])->setTime(0, 0, 0);
        $current = $from;
        $days    = [];
        while ($current <= $to) {
            $days[]  = $current;
            $current = $current->modify('+1 day');
        }
        return $this->disableDays(...$days);
    }

    public function disableWeek(int $weekNum): self
    {
        $disabled = array_filter(
            $this->days,
            static fn (DateTimeImmutable $d) => (int) $d->format('W') === $weekNum,
        );
        return $this->disableDays(...$disabled);
    }

    public function setDataLoader(DayDataLoaderInterface $dataLoader): self
    {
        return new self(
            date: $this->date,
            daysGenerator: $this->daysGenerator,
            startDay: $this->startDay,
            disabledDays: $this->disabledDays,
            disabledDayNames: $this->disabledDayNames,
            enabledDays: $this->enabledDays,
            dataLoader: $dataLoader,
            today: $this->today,
        );
    }

    // -------------------------------------------------------------------------
    // Calendar grid
    // -------------------------------------------------------------------------

    /**
     * Build the full calendar grid. Triggers DayDataLoaderInterface::load() for the range.
     *
     * Outer key = ISO week number (1–53).
     * Inner key = ISO weekday number (1 = Monday … 7 = Sunday).
     * Ghost days (adjacent-month padding) are present in Monthly grids to fill complete week rows.
     *
     * @return array<int, array<int, Day>>  [weekNum => [isoDayNum => Day]]
     */
    public function getDaysTable(): array
    {
        $thisMonthNum  = $this->date->format('m');
        $ghostsEnabled = $this->daysGenerator->hasGhostDays();
        $days          = $this->days;
        $today         = $this->getToday()->format('Y-m-d');
        $rows          = [];

        // Use the instance returned by load() — immutable loaders return a new populated object.
        $loader = $this->dataLoader?->load($days[0], $days[array_key_last($days)]);

        while ($days !== []) {
            $firstDay = $days[0];
            $weekNum  = (int) $firstDay->format('W');
            $row      = [];

            for ($i = (int) $firstDay->format('N'); $i <= 7 && $days !== []; $i++) {
                $day    = array_shift($days);
                $row[$i] = new Day(
                    date: $day,
                    ghost: $ghostsEnabled && $day->format('m') !== $thisMonthNum,
                    today: $day->format('Y-m-d') === $today,
                    enabled: $this->resolveEnabled($day),
                    data: $loader?->getData($day),
                );
            }

            $rows[$weekNum] = $row;
        }

        return $rows;
    }

    // -------------------------------------------------------------------------
    // Internal helpers
    // -------------------------------------------------------------------------

    private static function resolveToday(DateTimeImmutable|ClockInterface|null $today): DateTimeImmutable
    {
        if ($today instanceof ClockInterface) {
            return $today->now();
        }
        return $today ?? new DateTimeImmutable('now');
    }

    /**
     * Three-layer enable/disable resolution (highest priority first):
     *   1. enabledDays  — explicit exception, always on
     *   2. disabledDays — explicit date disable, always off
     *   3. disabledDayNames — weekday pattern, off unless overridden by layer 1
     */
    private function resolveEnabled(DateTimeImmutable $date): bool
    {
        $key = $date->format('Y-m-d');

        if (isset($this->enabledDays[$key])) {
            return true;
        }

        if (isset($this->disabledDays[$key])) {
            return false;
        }

        if ($this->disabledDayNames !== []) {
            return !in_array(DayName::fromDate($date), $this->disabledDayNames, true);
        }

        return true;
    }
}
