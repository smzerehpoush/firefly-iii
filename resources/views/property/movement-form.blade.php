@php($retry = old('kind') === $kind && (int) old('check_id') === (int) ($check?->id ?? 0))
<form action="{{ route('property.movements.save', $lease->id) }}" method="post" class="row g-2 mt-1 mb-3">
    @csrf
    <input type="hidden" name="reference" value="{{ $retry ? old('reference') : \Illuminate\Support\Str::uuid() }}">
    <input type="hidden" name="kind" value="{{ $kind }}">
    @if($check)<input type="hidden" name="check_id" value="{{ $check->id }}">@endif
    <label class="col-md-3">تاریخ<input class="form-control" type="date" name="occurred_on" min="{{ $lease->starts_on }}" max="{{ $today }}" value="{{ $retry ? old('occurred_on', $today) : $today }}" required></label>
    @foreach(match($kind) { 'receipt' => ['rent' => 'اجاره', 'deposit' => 'ودیعه'], 'refund' => ['deposit' => 'مبلغ استرداد'], 'charge' => ['charge' => 'مبلغ بدهی'], default => [] } as $field => $label)
        <label class="col-md-3">{{ $label }} (تومان)<input class="form-control" name="{{ $field }}" type="number" min="0" max="999999999999" value="{{ $retry ? old($field) : '' }}" placeholder="۰"></label>
    @endforeach
    @if($kind !== 'charge')
        <label class="col-md-3">حساب گردش
            <select class="form-select" name="bank_id">
                @foreach($accounts['bank_id'] as $account)
                    <option value="{{ $account->id }}" @selected((int) ($retry ? old('bank_id', $lease->bank_id) : $lease->bank_id) === $account->id)>{{ $account->name }}</option>
                @endforeach
            </select>
        </label>
    @endif
    <label class="col-12">شرح<input class="form-control" name="description" maxlength="200" value="{{ $retry ? old('description') : '' }}"></label>
    @if($kind !== 'charge')
        <details class="col-12" @if($retry && $errors->has('adopt')) open @endif>
            <summary>تطبیق با ثبت موجود</summary>
            <div class="row g-2 mt-1">
                <label class="col-md-4">شمارهٔ تراکنش موجود در Firefly<input class="form-control" type="number" name="adopt" min="1" value="{{ $retry ? old('adopt') : '' }}"></label>
                @if($check)
                    <label class="col-md-4">شمارهٔ رسید موجود همین قرارداد<input class="form-control" type="number" name="receipt_id" min="1" value="{{ $retry ? old('receipt_id') : '' }}"></label>
                @endif
                <label class="col-md-4 align-self-end"><input type="checkbox" class="form-check-input" name="separate" value="1" @checked($retry && old('separate'))> تراکنش مشابه مربوط به پرداخت دیگری است</label>
            </div>
        </details>
    @endif
    <div class="col-12"><button class="btn btn-primary" type="submit">{{ match($kind) { 'receipt' => 'ثبت دریافت', 'refund' => 'ثبت استرداد', 'charge' => 'ثبت بدهی', 'collection' => 'ثبت وصول چک' } }}</button></div>
</form>
