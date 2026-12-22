<?php

declare(strict_types=1);

namespace Tito10047\Calendar;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * @internal Resolves the "today" source given to Calendar::withToday() and AgendaView::withToday().
 */
final class Today
{
    /** Current moment: the fixed date, the clock's now(), or the server clock when null. */
    public static function resolve(DateTimeImmutable|ClockInterface|null $today): DateTimeImmutable
    {
        if ($today instanceof ClockInterface) {
            return $today->now();
        }
        return $today ?? new DateTimeImmutable('now');
    }

    /** Midnight of that calendar day (read in its own time zone), in PHP's default time zone. */
    public static function startOfDay(DateTimeImmutable|ClockInterface|null $today): DateTimeImmutable
    {
        return new DateTimeImmutable(self::resolve($today)->format('Y-m-d'));
    }
}
