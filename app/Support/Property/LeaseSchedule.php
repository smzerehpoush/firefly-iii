<?php

declare(strict_types=1);

namespace FireflyIII\Support\Property;

use Carbon\Carbon;
use FireflyIII\Support\Calendar\PersianCalendar;
use stdClass;

final class LeaseSchedule
{
    public static function today(): string
    {
        return Carbon::today('Asia/Tehran')->toDateString();
    }

    public static function date(string $date): Carbon
    {
        return Carbon::createFromFormat('!Y-m-d', $date, 'Asia/Tehran')->setTime(12, 0);
    }

    /** @return list<string> */
    public static function dates(stdClass $lease): array
    {
        if (!($lease->automatic_rent ?? true)) {
            return [];
        }
        $reference = self::date($lease->first_due_on);
        $month = PersianCalendar::addMonths(PersianCalendar::start($reference), 1);
        $dates = [$lease->first_due_on];
        for (; $month->toDateString() <= $lease->ends_on; $month = PersianCalendar::addMonths($month, 1)) {
            [$year, $number] = PersianCalendar::parts($month);
            $due = PersianCalendar::date($year, $number, min($lease->due_day, PersianCalendar::days($year, $number)), $reference)->toDateString();
            if ($due <= $lease->ends_on) {
                $dates[] = $due;
            }
        }

        return $dates;
    }

    public static function balance(stdClass $lease, iterable $movements, string $today): array
    {
        $balance = ['due' => (int) $lease->opening_debt, 'paid' => 0, 'held' => (int) $lease->opening_deposit,
            'next' => null, 'debt' => 0, 'credit' => 0];
        foreach ($movements as $movement) {
            if (null !== $movement->voided_at || $movement->occurred_on > $today || in_array($movement->kind ?? '', ['deposit_due', 'pending'], true)) {
                continue;
            }
            $balance['due'] += (int) $movement->charge;
            $balance['paid'] += (int) $movement->rent;
            $balance['held'] += (int) $movement->deposit;
        }
        foreach (self::dates($lease) as $due) {
            if ($due > $today) {
                $balance['next'] = $due;
                break;
            }
            $balance['due'] += (int) $lease->monthly_rent;
        }
        $balance['debt'] = max($balance['due'] - $balance['paid'], 0);
        $balance['credit'] = max($balance['paid'] - $balance['due'], 0);

        return $balance;
    }
}
