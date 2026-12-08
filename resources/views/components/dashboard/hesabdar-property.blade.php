<section class="hd-worklist" aria-labelledby="hd-property-heading">
    <div class="hd-worklist-heading"><span class="hd-metric-icon hd-metric-icon-blue"><i class="bi bi-buildings" aria-hidden="true"></i></span><h2 id="hd-property-heading">پیگیری اجاره‌ها</h2></div>
    @if($property['pending'] > 0)
        <a class="hd-worklist-row" href="{{ route('property.index', ['filter' => 'pending']) }}">
            <span><strong>واریزهای منتظر تطبیق</strong><small>ثبت‌های در انتظار بررسی</small></span><span class="hd-count">{{ (new \NumberFormatter('fa_IR', \NumberFormatter::DECIMAL))->format($property['pending']) }}</span>
        </a>
    @endif
    @if($property['reviews'] > 0)
        <a class="hd-worklist-row" href="{{ route('property.index', ['filter' => 'review']) }}">
            <span><strong>قراردادهای منتظر تأیید</strong><small>تنظیم سررسید و ودیعهٔ اولیه</small></span><span class="hd-count">{{ (new \NumberFormatter('fa_IR', \NumberFormatter::DECIMAL))->format($property['reviews']) }}</span>
        </a>
    @endif
    @foreach($property['upcoming'] as $item)
        <a class="hd-worklist-row" href="{{ route('property.show', $item['lease']->id) }}">
            <span><strong>{{ $item['lease']->unit_name }}</strong><small>{{ $item['lease']->tenant_name }}</small></span>
            <span class="hd-worklist-date">{{ \FireflyIII\Support\Calendar\PersianCalendar::format(\FireflyIII\Support\Property\LeaseSchedule::date($item['due']), 'd MMMM') }}</span>
        </a>
    @endforeach
    @if(!$property['pending'] && !$property['reviews'] && !$property['upcoming'])
        <p class="hd-worklist-empty">سررسید یا موردی برای پیگیری ثبت نشده است.</p>
    @endif
    <a class="hd-worklist-footer" href="{{ route('property.index') }}">باز کردن دفتر املاک <i class="bi bi-arrow-left" aria-hidden="true"></i></a>
</section>
