@extends('layout.v3.session', ['mainTitleIcon' => 'bi-buildings'])
@section('breadcrumbs')
    <div class="text-end"><a href="{{ route('property.index') }}">همهٔ املاک و قراردادها</a></div>
@endsection
@section('content')
    @php
        $toman = static fn ($value) => format_amount_by_symbol($value, 'تومان', 0);
        $dateLabel = static fn ($date) => $date ? \FireflyIII\Support\Calendar\PersianCalendar::format(\FireflyIII\Support\Property\LeaseSchedule::date($date)) : '—';
        $purposes = ['rent' => 'اجاره', 'deposit' => 'ودیعه', 'guarantee' => 'تضمین'];
        $statuses = ['pending' => 'در انتظار وصول', 'bounced' => 'برگشتی', 'collected' => 'وصول‌شده', 'returned' => 'پس‌داده‌شده'];
    @endphp
    <section class="card mb-3">
        <div class="card-body">
            <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3">
                @foreach(['ماندهٔ بدهی' => $balance['debt'], 'ودیعهٔ نگهداری‌شده' => $balance['held'], 'اجارهٔ ماهانه' => $lease->monthly_rent,
                    'ودیعهٔ توافق‌شده' => $lease->deposit_due, 'بستانکاری مستأجر' => $balance['credit']] as $label => $amount)
                    <div class="col"><div class="border-bottom pb-2 d-flex justify-content-between gap-3"><strong>{{ $label }}</strong><span>{!! $toman($amount) !!}</span></div></div>
                @endforeach
                @foreach(['سررسید بعدی اجاره' => $balance['next'], 'شروع قرارداد' => $lease->starts_on, 'پایان قرارداد' => $lease->ends_on] as $label => $date)
                    <div class="col"><div class="border-bottom pb-2 d-flex justify-content-between gap-3"><strong>{{ $label }}</strong><span>{{ $dateLabel($date) }}</span></div></div>
                @endforeach
            </div>
            @if($lease->notes)<p>{{ $lease->notes }}</p>@endif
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
            <details class="mt-2">
                <summary>سررسیدهای قرارداد</summary>
                <ul class="list-inline mt-2">
                    @foreach($dueDates as $date)
                        <li class="list-inline-item mb-1"><span class="badge text-bg-light">{{ $dateLabel($date) }}</span></li>
                    @endforeach
                </ul>
            </details>
            @if($canEdit)
                <details class="mt-2">
                    <summary class="text-primary">ویرایش قرارداد</summary>
                    @include('property.lease-form')
                </details>
            @endif
        </div>
    </section>
    @if($canEdit)
        <section class="card mb-3">
            <div class="card-header"><h2 class="card-title">ثبت مالی</h2></div>
            <div class="card-body">
                @foreach(['receipt' => 'دریافت اجاره یا ودیعه', 'refund' => 'استرداد ودیعه', 'charge' => 'افزودن بدهی'] as $kind => $heading)
                    <details class="mb-2" @if(old('kind') === $kind) open @endif>
                        <summary class="text-primary">{{ $heading }}</summary>
                        @include('property.movement-form', ['check' => null])
                    </details>
                @endforeach
            </div>
        </section>
    @endif
    <section class="card mb-3">
        <div class="card-header"><h2 class="card-title">چک‌ها</h2></div>
        <div class="card-body">
            @forelse($checks as $check)
                <details class="mb-2" @if((int) old('check_id') === (int) $check->id) open @endif>
                    <summary><bdi>{{ $check->number }}</bdi> · {{ $purposes[$check->purpose] }} · {!! $toman($check->amount) !!} · {{ $dateLabel($check->due_on) }} · {{ $statuses[$check->status] }}</summary>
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
    <section class="card mb-3">
        <div class="card-header"><h2 class="card-title">گردش قرارداد</h2></div>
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
