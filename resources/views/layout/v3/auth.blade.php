<!doctype html>
<html lang="{{ __('config.html_language') }}" @if(config('firefly.persian_calendar')) dir="rtl" class="hesabdar-rtl" @endif>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow, noarchive, noodp, NoImageIndex, noydir">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <!--
    (AUTH)
    If the base href URL begins with "http://" but you are sure it should start with "https://",
    please visit the following page: https://bit.ly/FF3-broken-base-href
    -->
    <base href="{{ route('index', null, true) }}/">
    <title>{{ config('firefly.persian_calendar') ? 'ورود به حسابدار' : __('firefly.login_page_title') }}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes"/>
    <meta name="theme-color" content="#007bff" media="(prefers-color-scheme: light)"/>
    <meta name="theme-color" content="#1a1a1a" media="(prefers-color-scheme: dark)"/>
    <meta name="color-scheme" content="light dark">
    @vite(['sass/app.scss'])
    <x-layout.fav-icons-clean />
    <script nonce="{{ $JS_NONCE }}">
        (() => {
            'use strict'
            document.documentElement.setAttribute('data-bs-theme', (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'))
        })()
    </script>
    @if(config('firefly.persian_calendar'))
        <link rel="stylesheet" href="{{ asset('hesabdar/theme.css') . '?v=' . filemtime(public_path('hesabdar/theme.css')) }}">
        <script nonce="{{ $JS_NONCE }}" src="{{ asset('hesabdar/calendar.js') . '?v=' . filemtime(public_path('hesabdar/calendar.js')) }}" defer></script>
    @endif
</head>
<body class="login-page bg-body-secondary {{ config('firefly.persian_calendar') ? 'hd-auth' : '' }}">
@if(config('firefly.persian_calendar'))
<main class="hd-auth-layout">
    <aside class="hd-auth-brand">
        <div class="hd-auth-wordmark">@include('components.layout.hesabdar-brand')</div>
        <h1>حساب‌ها و اجاره‌ها<br>در یک دفتر</h1>
        <div class="hd-auth-ledger" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div>
    </aside>
    <div class="login-box hd-auth-box">@yield('content')</div>
</main>
@else
<div class="login-box">
    <div class="login-logo">
        @if(true=== ($IS_DEMO_SITE ?? false))
            <img src="images/logo-session.png" width="68" height="100" alt="Logo" title="Logo"/><br>
            <a href="{{ route('index', null, true) }}"><strong>Firefly</strong> III</a>
        @endif
    </div>
    @yield('content')
</div>
@endif
@vite(['js/pages/blank.js'])
@yield('scripts')

</body>
</html>
