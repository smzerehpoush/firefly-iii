@extends('layout.v3.auth')
@section('content')

    @if(true===$IS_DEMO_SITE)
    <div class="card mb-2">
        <div class="card-body">
            <p>
                Welcome to the Firefly III demo!<br/>
                <br/>
                To log in, please use email address <strong>{{ $DEMO_USERNAME }}</strong> with password
                <strong>{{ $DEMO_PASSWORD }}</strong>.
            </p>
            </div>
    </div>
    @endif

    {{-- SUCCESS MESSAGE (ALWAYS SINGULAR) --}}
    @if(session()->has('success'))
        <div class="alert alert-success" role="alert">
            <strong>{{ trans('firefly.flash_success') }}</strong> {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul>
            @foreach($errors->getBags() as $bag)
                @foreach($bag->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            @endforeach
            </ul>
        </div>
    @endif

    @if(session('logoutMessage'))
    <div class="alert alert-primary" role="alert">
        {{ session('logoutMessage') }}
    </div>
    @endif



    <div class="card mb-2 hd-login-card">
        <div class="card-body login-card-body">
            @if(config('firefly.persian_calendar'))<h2 class="hd-login-title">ورود به دفتر</h2>@else<p class="login-box-msg">{{ __('firefly.sign_in_to_start') }}</p>@endif
            <form action="{{ route('login.post') }}" method="post" class="hd-login-form">
                <input type="hidden" name="_token" value="{{ csrf_token() }}"/>
                @if(config('firefly.authentication_guard') === 'web')
                <label class="form-label" for="login-email">{{ config('firefly.persian_calendar') ? 'ایمیل' : trans('form.email') }}</label>
                <div class="input-group mb-2"> <input type="email" id="login-email" autocomplete="username" name="email" autofocus required class="form-control" value="@if(true===$IS_DEMO_SITE){{ $DEMO_USERNAME }}@else{{ $email }}@endif">
                    <div class="input-group-text"> <em class="bi bi-envelope"></em> </div>
                </div>
                @else
                <label class="form-label" for="login-email">{{ trans('form.login_name') }}</label>
                <div class="input-group mb-2"> <input type="text" id="login-email" autocomplete="username" autofocus required name="{{ $usernameField }}" class="form-control" value="{{ $email }}">
                    <div class="input-group-text"> <em class="bi bi-person"></em> </div>
                </div>
                @endif
                <label class="form-label" for="password">{{ trans('form.password') }}</label>
                <div class="input-group mb-2">
                    <input type="password" id="password" name="password" class="form-control" @if(true===$IS_DEMO_SITE)value="{{ $DEMO_PASSWORD }}"@endif autocomplete="current-password" required>
                    <button class="input-group-text" type="button" id="togglePassword" aria-controls="password" aria-pressed="false" aria-label="{{ config('firefly.persian_calendar') ? 'نمایش رمز عبور' : 'Show password' }}">
                        <i class="bi bi-eye-slash" aria-hidden="true"></i>
                    </button>
                </div> <!--begin::Row-->
                <div class="row hd-login-submit">
                    <div class="col-12">
                        <div class="form-check"> <input class="form-check-input" name="remember" id="remember" type="checkbox" value="1"> <label class="form-check-label" for="remember">
                                {{ trans('form.remember_me') }}
                            </label> </div>
                    </div> <!-- /.col -->
                    <div class="col-12">
                        <div class="d-grid gap-2"> <button type="submit" class="btn btn-primary">{{ trans('firefly.sign_in') }}</button> </div>
                    </div> <!-- /.col -->
                </div> <!--end::Row-->
            </form>
            @if($allowReset)
            <p class="mb-1 mt-3"> <a href="{{ route('password.reset.request') }}">{{ trans('firefly.forgot_my_password') }}</a> </p>
            @endif
            @if($allowRegistration)
            <p class="mb-0"> <a class='text-center' href='{{ route('register') }}'>{{ trans('firefly.register_new_account') }}</a> </p>
            @endif
        </div> <!-- /.login-card-body -->
    </div>

@endsection
@section('scripts')
<script nonce="{{ $JS_NONCE }}">
    const togglePassword = document.querySelector('#togglePassword');
    const password = document.querySelector('#password');
    const icon = togglePassword.firstElementChild;
    togglePassword.addEventListener('click', () => {
        const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
        if('text' === type) {
            icon.classList.add('bi-eye');
            icon.classList.remove('bi-eye-slash');
        }
        if('password' === type) {
            icon.classList.add('bi-eye-slash');
            icon.classList.remove('bi-eye');
        }
        togglePassword.setAttribute('aria-pressed', String(type === 'text'));
        password.setAttribute('type', type);
    });
</script>
@endsection
