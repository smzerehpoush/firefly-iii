@if(config('firefly.persian_calendar'))
    @php
        $navigation = app(\FireflyIII\Support\Navigation::class);
        $range = $navigation->getViewRange(true);
        $start = session('start');
        $end = session('end');
        $periodLabel = \FireflyIII\Support\Calendar\PersianCalendar::format($start) . ' تا ' . \FireflyIII\Support\Calendar\PersianCalendar::format($end);
        $today = today(config('app.timezone'));
        $current = $navigation->startOfPeriod($today, $range);
        $previous = $navigation->startOfPeriod($navigation->subtractPeriod($start, $range), $range);
        $next = $navigation->startOfPeriod($navigation->addPeriod($start, $range), $range);
        $choices = [
            'دورهٔ جاری' => [$current, $navigation->endOfPeriod($current, $range)],
            'دورهٔ قبل' => [$previous, $navigation->endOfPeriod($previous, $range)],
            'دورهٔ بعد' => [$next, $navigation->endOfPeriod($next, $range)],
            '۷ روز اخیر' => [$today->copy()->subDays(6), $today],
            '۳۰ روز اخیر' => [$today->copy()->subDays(29), $today],
            'از ابتدای ماه' => [$navigation->startOfPeriod($today, '1M'), $today],
            'از ابتدای سال' => [$navigation->startOfPeriod($today, '1Y'), $today],
        ];
    @endphp
    <li class="nav-item dropdown" id="date-dropdown">
        <button type="button" class="nav-link" data-bs-toggle="dropdown" aria-expanded="false" aria-label="بازهٔ گزارش، {{ $periodLabel }}">
            <em class="bi bi-calendar" aria-hidden="true"></em>
            <span class="d-none d-md-inline">{{ $periodLabel }}</span><span class="d-md-none" aria-hidden="true">بازه</span>
        </button>
        <ul class="dropdown-menu">
            <li class="dropdown-header d-md-none">{{ $periodLabel }}</li>
            @foreach($choices as $label => [$from, $to])
                <li>
                    <form action="{{ route('daterange') }}?redirect=true" method="post">
                        @csrf
                        <input type="hidden" name="start" value="{{ $from->format('Y-m-d') }}">
                        <input type="hidden" name="end" value="{{ $to->format('Y-m-d') }}">
                        <input type="hidden" name="_from" value="{{ $FF3_FROM }}">
                        <button type="submit" class="dropdown-item">{{ $label }}</button>
                    </form>
                </li>
            @endforeach
            <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#customDateRangeModal">بازهٔ دلخواه</button></li>
        </ul>
    </li>
@else
<li class="nav-item dropdown" id="date-dropdown">
    <a
        href="#"
        class="nav-link"
        data-bs-toggle="dropdown"
        aria-expanded="false"
        id="date-range"
    >
        <em class="bi bi-calendar"></em>
        <span class="daterange-holder d-none d-md-inline"></span>
    </a>
    <ul
        x-data="dates" x-bind="eventListeners"
        class="dropdown-menu"

        aria-labelledby="date-range"
        style="--bs-dropdown-min-width: 8rem"
    >
        <li>
            <a href="#" class="dropdown-item daterange-current" @click="changeDateRange">current</a>
        </li>
        <li>
            <a href="#" @click="changeDateRange" class="dropdown-item daterange-next">next</a>
        </li>
        <li>
            <a href="#" class="dropdown-item daterange-prev" @click="changeDateRange">prev</a>
        </li>
        <li>
            <a href="#" class="dropdown-item daterange-today" @click="changeDateRange">today</a>
        </li>
        <li>
            <a href="#" class="dropdown-item daterange-7d" @click="changeDateRange">{{ __('firefly.last_seven_days') }}</a>
        </li>
        <li>
            <a href="#" class="dropdown-item daterange-30d" @click="changeDateRange">
                {{ __('firefly.last_thirty_days') }}
            </a>
        </li>
        <li>
            <a href="#" class="dropdown-item daterange-mtd" @click="changeDateRange">
                {{ __('firefly.month_to_date') }}
            </a>
        </li>
        <li>
            <a href="#" class="dropdown-item daterange-ytd" @click="changeDateRange">
                {{ __('firefly.year_to_date') }}
            </a>
        </li>
        <li>
            <a href="#" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#customDateRangeModal">
                {{ __('firefly.customRange') }}
            </a>
        </li>
    </ul>
</li>



@endif
