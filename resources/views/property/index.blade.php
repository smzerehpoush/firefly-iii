@extends('layout.v3.session', ['mainTitleIcon' => 'bi-buildings'])
@section('breadcrumbs')
    <div class="text-end"><a href="{{ route('index') }}">داشبورد</a></div>
@endsection
@section('content')
    @php
        $toman = static fn ($value) => format_amount_by_symbol($value, 'تومان', 0);
        $ready = collect($accounts)->every(static fn ($options) => $options->isNotEmpty());
        $importReport = $import ? json_decode($import, true, flags: JSON_THROW_ON_ERROR) : null;
    @endphp
    @if($importReport)
        <div class="alert alert-info d-flex flex-wrap gap-2 justify-content-between">
            <span>سوابق دفتر پیشین منتقل شده‌اند. {{ $importReport['pending'] }} ثبت برای تطبیق مالی در پرونده‌ها نگه داشته شده‌اند.</span>
            @if($canEdit)<a href="{{ route('property.source-backup') }}">دریافت پشتیبان دفتر پیشین</a>@endif
        </div>
    @endif
    <section class="card mb-3">
        <div class="card-header"><h2 class="card-title">قراردادها</h2></div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th>ملک و مستأجر</th><th>ماندهٔ بدهی</th><th>ودیعهٔ نزد شما</th><th>سررسید بعدی</th></tr></thead>
                <tbody>
                    @forelse($leases as $lease)
                        @php($balance = $balances[$lease->id])
                        <tr>
                            <th><a href="{{ route('property.show', $lease->id) }}">{{ $lease->unit_name }}</a><div class="fw-normal text-body-secondary">{{ $lease->tenant_name }}</div></th>
                            <td>{!! $toman($balance['debt']) !!}</td>
                            <td>{!! $toman($balance['held']) !!}</td>
                            <td>{{ $balance['next'] ? \FireflyIII\Support\Calendar\PersianCalendar::format(\FireflyIII\Support\Property\LeaseSchedule::date($balance['next'])) : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="p-3 text-body-secondary">قراردادی ثبت نشده است.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    @if($canEdit)
        <div class="row g-3 mb-3">
            @foreach([['units', 'ملک‌ها', 'ملک', 'address', 'نشانی', $units], ['tenants', 'مستأجرها', 'مستأجر', 'phone', 'شماره تماس', $tenants]] as [$type, $heading, $label, $field, $fieldLabel, $items])
                <div class="col-lg-6">
                    <section class="card h-100">
                        <div class="card-header"><h2 class="card-title">{{ $heading }}</h2></div>
                        <div class="card-body">
                            @foreach($items as $item)
                                <details class="mb-2">
                                    <summary>{{ $item->name }}</summary>
                                    @include('property.details-form', ['item' => $item])
                                </details>
                            @endforeach
                            <details @if($items->isEmpty()) open @endif>
                                <summary class="text-primary">افزودن {{ $label }}</summary>
                                @include('property.details-form', ['item' => null])
                            </details>
                        </div>
                    </section>
                </div>
            @endforeach
        </div>
        <section class="card mb-3">
            <div class="card-header"><h2 class="card-title">قرارداد جدید</h2></div>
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
