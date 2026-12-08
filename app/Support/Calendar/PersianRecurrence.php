<?php

declare(strict_types=1);

namespace FireflyIII\Support\Calendar;

use Carbon\Carbon;

final class PersianRecurrence
{
    public static function yearlyPattern(string $moment, Carbon $anchor): string
    {
        $date = '' === $moment ? $anchor : Carbon::parse($moment, $anchor->timezone);
        [, $month, $day] = PersianCalendar::parts($date);

        return sprintf('%02d-%02d', $month, $day);
    }

    /** @return iterable<Carbon> */
    public static function dates(Carbon $anchor, Carbon $from, string $type, string $moment, int $step, ?string $solarMonthDay = null): iterable
    {
        $yearly = 'yearly' === $type;
        $months = $yearly ? 12 : 1;
        $base = PersianCalendar::start($anchor, $months);
        $interval = max(1, $step) * $months;
        [$year, $month] = PersianCalendar::parts($base);
        [$fromYear, $fromMonth] = PersianCalendar::parts($from);
        $offset = (int) floor((($fromYear - $year) * 12 + $fromMonth - $month) / $interval);
        $offset = max(0, $offset);
        if ($yearly) {
            [$targetMonth, $targetDay] = array_map('intval', explode('-', $solarMonthDay ?? self::yearlyPattern($moment, $anchor)));
        } else {
            $targetMonth = 0;
            $targetDay = max(1, min(31, (int) $moment));
        }
        for ($index = $offset; ; ++$index) {
            $period = PersianCalendar::addMonths($base, $index * $interval);
            [$y, $m] = PersianCalendar::parts($period);
            $m = $targetMonth ?: $m;
            $limit = PersianCalendar::days($y, $m);
            if ('ndom' === $type) {
                [$ordinal, $weekday] = array_map('intval', explode(',', $moment . ',1'));
                $first = PersianCalendar::date($y, $m, 1, $period);
                $day = 1 + ($weekday - $first->dayOfWeekIso + 7) % 7 + 7 * (max(1, min(5, $ordinal)) - 1);
                // A missing fifth weekday falls back to the last occurrence in that month.
                if ($day > $limit) {
                    $day -= 7;
                }
            } else {
                $day = min($targetDay, $limit);
            }
            $date = PersianCalendar::date($y, $m, $day, $period);
            if ($date->gte($anchor) && $date->gte($from)) {
                yield $date;
            }
        }
    }
}
