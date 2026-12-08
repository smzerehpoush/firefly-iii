@extends('layout.v3.session', ['mainTitleIcon' => 'bi-buildings'])
@section('breadcrumbs')
    <div class="hd-page-action"><a href="{{ route('property.index') }}"><i class="bi bi-arrow-right" aria-hidden="true"></i> همهٔ قراردادها</a></div>
@endsection
@section('content')
    @php
        $toman = static fn ($value) => format_amount_by_symbol($value, 'تومان', 0, false);
        $dateLabel = static fn ($date) => $date ? \FireflyIII\Support\Calendar\PersianCalendar::format(\FireflyIII\Support\Property\LeaseSchedule::date($date)) : '—';
        $purposes = ['rent' => 'اجاره', 'deposit' => 'ودیعه', 'guarantee' => 'تضمین'];
        $statuses = ['pending' => 'در انتظار وصول', 'bounced' => 'برگشتی', 'collected' => 'وصول‌شده', 'returned' => 'پس‌داده‌شده'];
        $actions = ['receipt' => ['ثبت دریافت', 'bi-arrow-down-left'], 'refund' => ['استرداد ودیعه', 'bi-arrow-up-right'], 'charge' => ['افزودن بدهی', 'bi-journal-plus']];
    @endphp
    <nav class="hd-contract-navigation" aria-label="بخش‌های پرونده">
        <a href="#property-overview">خلاصه</a>
        @if($canEdit)<a href="#property-actions">ثبت مالی</a>@endif
        <a href="#property-checks">چک‌ها</a><a href="#property-history">گردش قرارداد</a>
    </nav>
    <section class="card hd-lease-overview" id="property-overview">
        <div class="card-body">
            <div class="hd-lease-metrics">
                <div class="hd-lease-main"><span>ماندهٔ بدهی</span><strong>{!! $toman($balance['debt']) !!}</strong></div>
                <div><span>ودیعهٔ ثبت‌شده</span><strong>{!! $toman($balance['held']) !!}</strong></div>
                <div><span>اجارهٔ ماهانه</span><strong>{!! $toman($lease->monthly_rent) !!}</strong></div>
                <div><span>سررسید بعدی</span><strong>{{ $dateLabel($balance['next']) }}</strong></div>
            </div>
            <dl class="hd-lease-details">
                <div><dt>شروع قرارداد</dt><dd>{{ $dateLabel($lease->starts_on) }}</dd></div>
                <div><dt>پایان قرارداد</dt><dd>{{ $dateLabel($lease->ends_on) }}</dd></div>
                <div><dt>ودیعهٔ توافق‌شده</dt><dd>{!! $toman($lease->deposit_due) !!}</dd></div>
                @if($balance['credit'] > 0)<div><dt>بستانکاری مستأجر</dt><dd>{!! $toman($balance['credit']) !!}</dd></div>@endif
            </dl>
            @if($lease->notes)<p class="hd-lease-note">{{ $lease->notes }}</p>@endif
            @if(!$lease->automatic_rent || !$lease->opening_deposit_known)
                <div class="alert alert-info mt-3">
                    @if(!$lease->automatic_rent)<div>سررسیدهای جدید پس از تأیید قرارداد ایجاد می‌شوند. بدهی‌های ثبت‌شدهٔ قبلی در گردش آمده‌اند.</div>@endif
                    @if(!$lease->opening_deposit_known)<div>مبلغ ودیعهٔ ابتدای قرارداد مشخص نیست. فقط دریافت و استرداد ثبت‌شده در مانده آمده است.</div>@endif
                    @if($canEdit)
                        <form class="row g-2 align-items-end mt-1" method="post" action="{{ route('property.confirm-import', $lease->id) }}">
                            @csrf
                            @if(!$lease->opening_deposit_known)<label class="col-md-4">تأیید ودیعهٔ اولیه (تومان)<input class="form-control" name="opening_deposit" type="number" min="0" max="999999999999"></label>@endif
                            @if(!$lease->automatic_rent && $lease->ends_on >= $today)
                                <label class="col-md-3">اولین سررسید جدید<input class="form-control" type="date" name="first_due_on"></label>
                                <label class="col-md-3">روز ماه شمسی<input class="form-control" name="due_day" type="number" min="1" max="31" value="{{ $lease->due_day }}"></label>
                            @endif
                            <div class="col-auto"><button type="submit" class="btn btn-outline-primary">تأیید</button></div>
                        </form>
                    @endif
                </div>
            @endif
            <details class="hd-inline-details">
                <summary>سررسیدهای قرارداد</summary>
                <ul class="list-inline mt-2">
                    @foreach($dueDates as $date)
                        <li class="list-inline-item mb-1"><span class="badge text-bg-light">{{ $dateLabel($date) }}</span></li>
                    @endforeach
                </ul>
            </details>
            @if($canEdit)
                <details class="hd-inline-details">
                    <summary class="text-primary">ویرایش قرارداد</summary>
                    @include('property.lease-form')
                </details>
            @endif
        </div>
    </section>
    @if($canEdit)
        <section class="card hd-movement-actions" id="property-actions">
            <div class="card-header hd-panel-heading"><h2>ثبت مالی</h2></div>
            <div class="card-body hd-action-list">
                @foreach($actions as $kind => [$heading, $icon])
                    <details name="record-movement" @if(old('kind', $operation) === $kind) open @endif>
                        <summary><i class="bi {{ $icon }}" aria-hidden="true"></i> {{ $heading }} <i class="bi bi-chevron-down" aria-hidden="true"></i></summary>
                        <div class="hd-action-editor">@include('property.movement-form', ['check' => null])</div>
                    </details>
                @endforeach
            </div>
        </section>
    @endif
    <section class="card mb-3 hd-checks" id="property-checks">
        <div class="card-header hd-panel-heading"><h2>چک‌ها</h2></div>
        <div class="card-body">
            @forelse($checks as $check)
                <details class="hd-check-entry" @if((int) old('check_id') === (int) $check->id) open @endif>
                    <summary><strong><bdi>{{ $check->number }}</bdi> <small>{{ $purposes[$check->purpose] }}</small></strong><span>{!! $toman($check->amount) !!}</span><span>{{ $dateLabel($check->due_on) }}</span><span class="hd-status">{{ $statuses[$check->status] }}</span></summary>
                    @if($canEdit && $check->status !== 'collected')
                        @if($check->purpose !== 'guarantee' && in_array($check->status, ['pending', 'bounced'], true))
                            <details class="mt-2" @if((int) old('check_id') === (int) $check->id) open @endif>
                                <summary class="text-primary">ثبت وصول چک</summary>
                                @include('property.movement-form', ['kind' => 'collection'])
                            </details>
                        @endif
                        <form class="d-flex gap-2 my-2" method="post" action="{{ route('property.checks.status', [$lease->id, $check->id]) }}">
                            @csrf
                            <select class="form-select w-auto" name="status" aria-label="وضعیت چک">
                                @foreach(['pending', 'bounced', 'returned'] as $status)
                                    <option value="{{ $status }}" @selected($check->status === $status)>{{ $statuses[$status] }}</option>
                                @endforeach
                            </select>
                            <button class="btn btn-outline-primary" type="submit">ذخیرهٔ وضعیت</button>
                        </form>
                    @endif
                </details>
            @empty
                <p class="text-body-secondary mb-2">چکی برای این قرارداد ثبت نشده است.</p>
            @endforelse
            @if($canEdit)
                <details class="mt-2">
                    <summary class="text-primary">افزودن چک</summary>
                    <form class="row g-2 align-items-end mt-1" method="post" action="{{ route('property.checks.save', $lease->id) }}">
                        @csrf
                        <label class="col-md-3">شماره چک<input class="form-control" name="number" maxlength="57" required></label>
                        <label class="col-md-2">بابت<select class="form-select" name="purpose">@foreach($purposes as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label>
                        <label class="col-md-2">سررسید<input class="form-control" type="date" name="due_on" required></label>
                        <label class="col-md-3">مبلغ (تومان)<input class="form-control" type="number" name="amount" min="1" max="999999999999" required></label>
                        <div class="col-md-2"><button class="btn btn-primary" type="submit">ذخیرهٔ چک</button></div>
                    </form>
                </details>
            @endif
        </div>
    </section>
    <section class="card mb-3 hd-contract-history" id="property-history">
        <div class="card-header hd-panel-heading"><h2>گردش قرارداد</h2></div>
        <div class="table-responsive">
            <table class="table table-hover mb-0" aria-label="گردش قرارداد">
                <thead><tr><th>تاریخ</th><th>شرح</th><th>دریافت اجاره</th><th>تغییر ودیعه</th><th>بدهی افزوده</th><th>تراکنش</th><th>وضعیت</th></tr></thead>
                <tbody>
                    @forelse($movements as $movement)
                        <tr class="{{ $movement->voided_at ? 'text-body-secondary' : '' }}">
                            <td>{{ $dateLabel($movement->occurred_on) }}</td>
                            <th>{{ $movement->description }} <small class="d-block text-body-secondary">رسید {{ $movement->id }}</small></th>
                            <td>{!! $toman($movement->rent) !!}</td>
                            <td>{!! $toman($movement->deposit) !!} @if($movement->unallocated)<small class="d-block">تخصیص‌نیافته {!! $toman($movement->unallocated) !!}</small>@endif</td>
                            <td>{!! $toman($movement->charge) !!} @if($movement->kind === 'deposit_due')<small class="d-block">تعهد افزایش ودیعه</small>@endif</td>
                            <td>@if($movement->transaction_group_id && !$movement->voided_at)<a href="{{ route('transactions.show', $movement->transaction_group_id) }}">نمایش تراکنش</a>@else — @endif</td>
                            <td>
                                @if($movement->voided_at)
                                    ابطال‌شده <small class="d-block">{{ $movement->void_reason }}</small>
                                @elseif($canEdit)
                                    @if($movement->kind === 'pending')<strong class="text-warning-emphasis">در انتظار تطبیق</strong>@endif
                                    <details>
                                        <summary>ابطال</summary>
                                        <form method="post" class="mt-2" action="{{ route('property.movements.void', [$lease->id, $movement->id]) }}">
                                            @csrf
                                            <label>دلیل ابطال<input class="form-control form-control-sm" name="reason" maxlength="200" required></label>
                                            <button type="submit" class="btn btn-outline-danger btn-sm mt-1">تأیید ابطال</button>
                                        </form>
                                    </details>
                                @else
                                    {{ $movement->kind === 'pending' ? 'در انتظار تطبیق' : 'ثبت‌شده' }}
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-body-secondary">گردشی برای این قرارداد ثبت نشده است.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
@section('scripts')
    @vite(['js/pages/generic.js'])
@endsection
