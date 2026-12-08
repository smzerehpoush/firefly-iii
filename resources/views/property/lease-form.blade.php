<form class="row g-3" action="{{ route('property.leases.save', $lease?->id) }}" method="post">
    @csrf
    @if($lease)
        <input type="hidden" name="unit_id" value="{{ $lease->unit_id }}">
        <input type="hidden" name="tenant_id" value="{{ $lease->tenant_id }}">
    @else
        <label class="col-md-6">ملک
            <select class="form-select" name="unit_id" required>
                <option value="">انتخاب ملک</option>
                @foreach($units as $unit)<option value="{{ $unit->id }}" @selected((int) old('unit_id') === (int) $unit->id)>{{ $unit->name }}</option>@endforeach
            </select>
        </label>
        <label class="col-md-6">مستأجر
            <select class="form-select" name="tenant_id" required>
                <option value="">انتخاب مستأجر</option>
                @foreach($tenants as $tenant)<option value="{{ $tenant->id }}" @selected((int) old('tenant_id') === (int) $tenant->id)>{{ $tenant->name }}</option>@endforeach
            </select>
        </label>
    @endif
    @foreach(['starts_on' => 'شروع قرارداد', 'ends_on' => 'پایان قرارداد', 'first_due_on' => 'نخستین سررسید'] as $name => $label)
        <label class="col-md-3">{{ $label }}<input class="form-control" type="date" name="{{ $name }}" value="{{ old($name, $lease?->{$name}) }}" required></label>
    @endforeach
    <label class="col-md-3">روز سررسید در ماه شمسی<input class="form-control" type="number" min="1" max="31" name="due_day" value="{{ old('due_day', $lease?->due_day ?? 5) }}" required></label>
    @foreach(['monthly_rent' => 'اجارهٔ ماهانه', 'deposit_due' => 'ودیعهٔ توافق‌شده', 'opening_debt' => 'بدهی پیش از قرارداد', 'opening_deposit' => 'ودیعهٔ قبلاً دریافت‌شده'] as $name => $label)
        <label class="col-md-3">{{ $label }} (تومان)<input class="form-control" type="number" min="0" max="999999999999" name="{{ $name }}" value="{{ old($name, $lease?->{$name}) }}" placeholder="۰"></label>
    @endforeach
    @foreach(['bank_id' => 'حساب دریافت یا پرداخت', 'rent_account_id' => 'حساب درآمد اجاره', 'deposit_account_id' => 'حساب بدهی ودیعه'] as $name => $label)
        <label class="col-md-4">{{ $label }}
            <select class="form-select" name="{{ $name }}" required>
                <option value="">انتخاب حساب</option>
                @foreach($accounts[$name] as $account)
                    <option value="{{ $account->id }}" @selected((int) old($name, $lease?->{$name}) === $account->id)>{{ $account->name }}</option>
                @endforeach
            </select>
        </label>
    @endforeach
    <label class="col-12">یادداشت <textarea name="notes" class="form-control" rows="2" maxlength="4000">{{ old('notes', $lease?->notes) }}</textarea></label>
    <div class="col-12"><button class="btn btn-primary" type="submit">ذخیرهٔ قرارداد</button></div>
</form>
