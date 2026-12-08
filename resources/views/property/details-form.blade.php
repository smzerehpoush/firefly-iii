<form class="row gx-2 gy-2 align-items-end mt-1 mb-3" method="post" action="{{ route('property.' . $type . '.save', $item?->id) }}">
    @csrf
    <label class="col-md-5">نام {{ $label }}<input class="form-control" name="name" value="{{ $item?->name }}" maxlength="160" required></label>
    <label class="col-md-5">{{ $fieldLabel }}<input class="form-control" name="{{ $field }}" value="{{ $item?->{$field} }}" maxlength="{{ $field === 'phone' ? '40' : '500' }}"></label>
    <div class="col-md-2"><button class="btn btn-primary" type="submit">ذخیره</button></div>
</form>
