@extends('layout.v3.session', ['mainTitleIcon' => 'bi-buildings'])
@section('breadcrumbs')
    <div class="hd-page-action">
        @if($canEdit)
            <a href="#new-contract" class="btn btn-primary"><i class="bi bi-plus-lg" aria-hidden="true"></i> قرارداد جدید</a>
        @else
            <a href="{{ route('index') }}"><i class="bi bi-arrow-right" aria-hidden="true"></i> خانه</a>
        @endif
    </div>
@endsection
@section('content')
    @php
        $toman = static fn ($value) => format_amount_by_symbol($value, 'تومان', 0, false);
        $ready = collect($accounts)->every(static fn ($options) => $options->isNotEmpty());
        $importReport = $import ? json_decode($import, true, flags: JSON_THROW_ON_ERROR) : null;
        $number = new \NumberFormatter('fa_IR', \NumberFormatter::DECIMAL);
    @endphp
    <section class="card hd-property-board" aria-labelledby="contracts-heading">
        <div class="card-header hd-board-header">
            <div class="hd-panel-heading">
                <h2 id="contracts-heading">قراردادها</h2>
                <form action="{{ route('property.index') }}" method="get" class="hd-contract-search">
                    <input type="hidden" name="filter" value="{{ $filter }}">
                    <label class="visually-hidden" for="contract-search">جست‌وجوی ملک یا مستأجر</label>
                    <input type="search" id="contract-search" name="q" class="form-control" value="{{ $query }}" placeholder="نام ملک یا مستأجر">
                    <button class="btn" aria-label="جست‌وجو"><i class="bi bi-search" aria-hidden="true"></i></button>
                </form>
            </div>
            <nav class="hd-filters" aria-label="وضعیت قرارداد">
                @foreach(['all' => 'همه', 'current' => 'جاری', 'review' => 'منتظر تأیید', 'pending' => 'منتظر تطبیق'] as $key => $label)
                    <a href="{{ route('property.index', ['filter' => $key, 'q' => $query ?: null]) }}" @if($filter === $key) aria-current="page" @endif>{{ $label }} <span>{{ $number->format($totals[$key]) }}</span></a>
                @endforeach
            </nav>
        </div>
        <div class="table-responsive">
            <table class="table hd-contract-table align-middle mb-0">
                <thead><tr><th scope="col">ملک و مستأجر</th><th scope="col">ماندهٔ بدهی</th><th scope="col">ودیعهٔ ثبت‌شده</th><th scope="col">سررسید بعدی</th><th scope="col"><span class="visually-hidden">اقدام</span></th></tr></thead>
                <tbody>
                    @forelse($leases as $lease)
                        @php($balance = $balances[$lease->id])
                        <tr>
                            <th scope="row">
                                <a class="hd-contract-name" href="{{ route('property.show', $lease->id) }}"><span class="hd-property-icon"><i class="bi bi-buildings" aria-hidden="true"></i></span><span>{{ $lease->unit_name }}<small>{{ $lease->tenant_name }}</small></span></a>
                            </th>
                            <td data-label="ماندهٔ بدهی">{!! $toman($balance['debt']) !!}</td>
                            <td data-label="ودیعهٔ ثبت‌شده">{!! $toman($balance['held']) !!}</td>
                            <td data-label="سررسید بعدی">
                                @if($balance['next'])
                                    {{ \FireflyIII\Support\Calendar\PersianCalendar::format(\FireflyIII\Support\Property\LeaseSchedule::date($balance['next'])) }}
                                @elseif($lease->ends_on < $today)
                                    <span class="hd-status">پایان‌یافته</span>
                                @elseif(!$lease->automatic_rent)
                                    <span class="hd-status hd-status-review">منتظر تأیید</span>
                                @else
                                    <span aria-label="سررسیدی ثبت نشده">—</span>
                                @endif
                                @if($pending->get($lease->id, 0) > 0)<a class="hd-pending-link" href="{{ route('property.show', $lease->id) }}#property-history">{{ $number->format($pending[$lease->id]) }} واریز منتظر تطبیق</a>@endif
                            </td>
                            <td class="hd-contract-action">
                                @if($canEdit)
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('property.show', [$lease->id, 'operation' => 'receipt']) }}#property-actions"><i class="bi bi-plus-lg" aria-hidden="true"></i> ثبت دریافت</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr class="hd-empty-row"><td colspan="5" class="text-body-secondary"><i class="bi bi-folder2-open" aria-hidden="true"></i> {{ $query || $filter !== 'all' ? 'قراردادی با این مشخصات پیدا نشد.' : 'هنوز قراردادی ثبت نشده است.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($importReport && $canEdit)
            <div class="card-footer hd-archive-footer"><a href="{{ route('property.source-backup') }}"><i class="bi bi-download" aria-hidden="true"></i> دریافت پشتیبان دفتر پیشین</a></div>
        @endif
    </section>
    @if($canEdit)
        <div class="row g-3 hd-property-directory">
            @foreach([['units', 'ملک‌ها', 'ملک', 'address', 'نشانی', $units], ['tenants', 'مستأجرها', 'مستأجر', 'phone', 'شماره تماس', $tenants]] as [$type, $heading, $label, $field, $fieldLabel, $items])
                <div class="col-lg-6">
                    <section class="card h-100" id="{{ $type }}">
                        <div class="card-header hd-panel-heading"><h2>{{ $heading }}</h2><span class="hd-count">{{ $number->format($items->count()) }}</span></div>
                        <div class="card-body">
                            @foreach($items as $item)
                                <details class="hd-directory-entry">
                                    <summary>{{ $item->name }}</summary>
                                    @include('property.details-form', ['item' => $item])
                                </details>
                            @endforeach
                            <details class="hd-directory-add" @if($items->isEmpty()) open @endif>
                                <summary><i class="bi bi-plus-lg" aria-hidden="true"></i> افزودن {{ $label }}</summary>
                                @include('property.details-form', ['item' => null])
                            </details>
                        </div>
                    </section>
                </div>
            @endforeach
        </div>
        <section class="card hd-new-contract" id="new-contract">
            <div class="card-header hd-panel-heading"><h2>قرارداد جدید</h2></div>
            <div class="card-body">
                @if($ready && $units->isNotEmpty() && $tenants->isNotEmpty())
                    @include('property.lease-form', ['lease' => null])
                @else
                    <p class="mb-0">برای قرارداد، یک ملک و یک مستأجر لازم است. در حساب‌های همین دفتر هم حساب دارایی تومانی، حساب درآمد اجاره و حساب بدهی تومانی ودیعه را تعریف کنید.</p>
                    @foreach(['bank_id' => ['asset', 'ایجاد حساب دارایی'], 'rent_account_id' => ['revenue', 'ایجاد حساب درآمد'], 'deposit_account_id' => ['liabilities', 'ایجاد حساب بدهی']] as $field => [$type, $button])
                        @if($accounts[$field]->isEmpty())
                            <a class="btn btn-outline-primary btn-sm mt-2" href="{{ route('accounts.create', [$type]) }}">{{ $button }}</a>
                        @endif
                    @endforeach
                @endif
            </div>
        </section>
    @endif
@endsection
@section('scripts')
    @vite(['js/pages/generic.js'])
@endsection
