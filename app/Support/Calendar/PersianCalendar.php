<?php

declare(strict_types=1);

namespace FireflyIII\Support\Calendar;

use Carbon\Carbon;
use DateTimeInterface;
use IntlCalendar;
use IntlDateFormatter;
use InvalidArgumentException;

final class PersianCalendar
{
    public static function enabled(): bool
    {
        return (bool) config('firefly.persian_calendar', false);
    }

    /** @return array{int, int, int} */
    public static function parts(DateTimeInterface $date): array
    {
        $calendar = self::calendar($date->getTimezone()->getName());
        $calendar->setTime((float) $date->format('Uv'));

        return [(int) $calendar->get(IntlCalendar::FIELD_YEAR), 1 + (int) $calendar->get(IntlCalendar::FIELD_MONTH),
            (int) $calendar->get(IntlCalendar::FIELD_DAY_OF_MONTH)];
    }

    public static function days(int $year, int $month): int
    {
        $calendar = self::calendar('UTC');
        $calendar->set($year, $month - 1, 1, 12, 0, 0);

        return (int) $calendar->getActualMaximum(IntlCalendar::FIELD_DAY_OF_MONTH);
    }

    public static function date(int $year, int $month, int $day, Carbon $reference): Carbon
    {
        $calendar = self::calendar($reference->timezoneName);
        $calendar->set($year, $month - 1, $day, 12, 0, 0);
        $milliseconds = $calendar->getTime();
        if (false === $milliseconds) {
            throw new InvalidArgumentException('Invalid Persian calendar date.');
        }

        return Carbon::createFromTimestampMs($milliseconds, $reference->timezone)
            ->setTime($reference->hour, $reference->minute, $reference->second, $reference->microsecond);
    }

    public static function addMonths(Carbon $date, int $months): Carbon
    {
        [$y, $m, $d] = self::parts($date);
        $index = $y * 12 + $m - 1 + $months;
        $year = (int) floor($index / 12);
        $month = $index - $year * 12 + 1;

        return self::date($year, $month, min($d, self::days($year, $month)), $date);
    }

    public static function monthSpan(string $frequency): ?int
    {
        return match ($frequency) {
            '1M', 'MTD', 'month', 'monthly' => 1,
            '3M', 'QTD', 'quarter', 'quarterly' => 3,
            '6M', 'half-year', 'half_year' => 6,
            '1Y', 'YTD', 'year', 'yearly' => 12,
            default => null,
        };
    }

    public static function start(Carbon $date, int $span = 1): Carbon
    {
        [$year, $month] = self::parts($date);

        return self::date($year, intdiv($month - 1, $span) * $span + 1, 1, $date)->startOfDay();
    }

    public static function end(Carbon $date, int $span = 1): Carbon
    {
        return self::addMonths(self::start($date, $span), $span)->subDay()->endOfDay()->milli(0);
    }

    public static function format(Carbon $date, string $pattern = 'd MMMM y'): string
    {
        $formatter = new IntlDateFormatter('fa_IR@calendar=persian', IntlDateFormatter::NONE,
            IntlDateFormatter::NONE, $date->timezoneName, IntlDateFormatter::TRADITIONAL, $pattern);

        return (string) $formatter->format($date);
    }

    public static function display(Carbon $date, string $gregorianFormat): string
    {
        return self::enabled() ? self::format($date) : $date->isoFormat($gregorianFormat);
    }

    private static function calendar(string $timezone): IntlCalendar
    {
        $calendar = IntlCalendar::createInstance($timezone, 'fa_IR@calendar=persian');
        if (!$calendar instanceof IntlCalendar) {
            throw new InvalidArgumentException('Unable to initialize the Persian calendar.');
        }
        $calendar->clear();
        $calendar->setLenient(false);

        return $calendar;
    }
}
