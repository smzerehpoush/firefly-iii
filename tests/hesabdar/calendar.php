<?php

declare(strict_types=1);

use Carbon\Carbon;
use FireflyIII\Models\Recurrence;
use FireflyIII\Models\RecurrenceRepetition;
use FireflyIII\Repositories\Recurring\RecurringRepository;
use FireflyIII\Support\Calendar\PersianCalendar;
use FireflyIII\Support\Navigation;
use FireflyIII\Support\Property\LeaseSchedule;
use Illuminate\Contracts\Console\Kernel;

$root = getenv('FIREFLY_APP_ROOT') ?: dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function same(mixed $actual, mixed $expected): void
{
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode(['actual' => $actual, 'expected' => $expected], JSON_THROW_ON_ERROR));
    }
}

config(['firefly.persian_calendar' => true, 'app.timezone' => 'Asia/Tehran']);
$reference = Carbon::parse('2026-03-20 12:00:00', 'Asia/Tehran');
$navigation = new Navigation();
same(PersianCalendar::parts($reference), [1404, 12, 29]);
same(PersianCalendar::days(1403, 12), 30);
same(PersianCalendar::days(1404, 12), 29);
same($navigation->updateStartDate('1M', $reference)->toDateString(), '2026-02-20');
same($navigation->updateEndDate('1M', $reference)->toDateString(), '2026-03-20');
same($navigation->startOfPeriod($reference->copy()->addDay(), '1M')->toDateString(), '2026-03-21');
same($navigation->startOfPeriod($reference, '1W')->dayOfWeek, Carbon::SATURDAY);
same($navigation->periodKey($reference, 'Y-m'), '1404-12');
same($navigation->periodKey($reference->copy()->addDay(), 'Y-m'), '1405-01');

$recurrence = new Recurrence();
$recurrence->calendar = 'persian';
$recurrence->first_date = PersianCalendar::date(1404, 6, 31, $reference)->startOfDay();
$repetition = new RecurrenceRepetition(['repetition_type' => 'monthly', 'repetition_moment' => '31', 'weekend' => 1]);
$repetition->setRelation('recurrence', $recurrence);
$repository = app(RecurringRepository::class);
$next = $repository->getXOccurrences($repetition, $recurrence->first_date, 8);
same(PersianCalendar::parts($next[0]), [1404, 6, 31]);
same(PersianCalendar::parts($next[1]), [1404, 7, 30]);
same(PersianCalendar::parts($next[6]), [1404, 12, 29]);
same(PersianCalendar::parts($next[7]), [1405, 1, 31]);
$since = $repository->getXOccurrencesSince($repetition, $recurrence->first_date, $next[6], 1);
same(PersianCalendar::parts($since[0]), [1405, 1, 31]);
$recurrence->first_date = PersianCalendar::date(1405, 1, 5, $reference)->startOfDay();
$repetition->repetition_moment = '5';
$fifths = $repository->getXOccurrences($repetition, $recurrence->first_date, 4);
same(array_map(static fn (Carbon $date): string => $date->toDateString(), $fifths),
    ['2026-03-25', '2026-04-25', '2026-05-26', '2026-06-26']);
same(array_map(static fn (Carbon $date): int => PersianCalendar::parts($date)[2], $fifths), [5, 5, 5, 5]);

$lease = (object) ['first_due_on' => '2026-03-25', 'ends_on' => '2026-06-26', 'due_day' => 5,
    'monthly_rent' => 100, 'opening_debt' => 10, 'opening_deposit' => 50];
same(LeaseSchedule::dates($lease), ['2026-03-25', '2026-04-25', '2026-05-26', '2026-06-26']);
$movement = (object) ['voided_at' => null, 'occurred_on' => '2026-04-01', 'charge' => 25, 'rent' => 80, 'deposit' => 12];
same(LeaseSchedule::balance($lease, [$movement], '2026-04-25'),
    ['due' => 235, 'paid' => 80, 'held' => 62, 'next' => '2026-05-26', 'debt' => 155, 'credit' => 0]);
$lease->due_day = 31;
$lease->first_due_on = '2025-09-22';
$lease->ends_on = '2026-04-20';
$leaseDates = LeaseSchedule::dates($lease);
same(PersianCalendar::parts(LeaseSchedule::date($leaseDates[6])), [1404, 12, 29]);
same(PersianCalendar::parts(LeaseSchedule::date($leaseDates[7])), [1405, 1, 31]);

config(['firefly.persian_calendar' => false]);
same($navigation->startOfPeriod($reference, '1M')->toDateString(), '2026-03-01');
echo "Persian month/year boundaries, grouped report keys, leap Esfand and recurrence anchors verified.\n";
