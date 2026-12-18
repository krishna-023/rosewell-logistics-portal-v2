<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="Rosewell Logistics Inc. provides FTL tri-axle, LTL and straight truck tailgate freight services from Georgetown, Ontario.">
    <meta name="theme-color" content="#8b0000">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    @if (request()->is('driver*'))
        <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
        <link rel="apple-touch-icon" href="{{ asset('images/pwa-192.png') }}">
    @endif
    <title>@yield('title', 'Rosewell Logistics Inc.') | Rosewell Logistics Inc.</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:ital,wght@1,700;1,800&family=Barlow:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @stack('head')
</head>
<body
    @auth
        data-notifications-url="{{ auth()->user()->isDriver() ? route('driver.messages.notifications') : route('dispatch.messages.notifications') }}"
        data-notification-read-base="{{ auth()->user()->isDriver() ? url('/driver/messages/notifications') : url('/dispatch/messages/notifications') }}"
    @endauth
>
<header class="site-header">
    <div class="wrap header-inner">
        <a class="logo" href="{{ route('home') }}" aria-label="Rosewell Logistics home"><img src="{{ asset('images/rosewell-logo.webp') }}" alt="Rosewell Logistics Inc."><span>ROSE<b>WELL</b><small>LOGISTICS INC.</small></span></a>
        <nav aria-label="Main navigation">
            <a class="{{ request()->routeIs('home') ? 'on' : '' }}" href="{{ route('home') }}">Home</a>
            <a class="{{ request()->routeIs('services') ? 'on' : '' }}" href="{{ route('services') }}">Services</a>
            <a class="{{ request()->routeIs('about') ? 'on' : '' }}" href="{{ route('about') }}">About</a>
            <a class="{{ request()->routeIs('quote.*') ? 'on' : '' }}" href="{{ route('quote.create') }}">Get a quote</a>
            @if (auth()->check() && auth()->user()->isDispatchStaff())
                <a class="{{ request()->routeIs('dispatch.*') && !request()->routeIs('dispatch.messages.*') && !request()->routeIs('dispatch.tracking') ? 'on' : '' }}" href="{{ route('dispatch.index') }}">Dispatch portal</a>
                <a class="{{ request()->routeIs('dispatch.tracking*') ? 'on' : '' }}" href="{{ route('dispatch.tracking') }}">Live tracking</a>
                <a class="{{ request()->routeIs('dispatch.messages.*') ? 'on' : '' }}" href="{{ route('dispatch.messages.index') }}">Messages <span class="nav-message-count" data-message-count>{{ auth()->user()->unreadNotifications()->count() ?: '' }}</span></a>
                @if (auth()->user()->isAdmin())
                    <a class="{{ request()->routeIs('dispatch.drivers.*') ? 'on' : '' }}" href="{{ route('dispatch.drivers.index') }}">Drivers</a>
                @endif
            @elseif (auth()->check() && auth()->user()->isDriver())
                <a class="{{ request()->routeIs('driver.dashboard') || request()->routeIs('driver.loads.*') ? 'on' : '' }}" href="{{ route('driver.dashboard') }}">My loads</a>
                <a class="{{ request()->routeIs('driver.messages.*') ? 'on' : '' }}" href="{{ route('driver.messages.index') }}">Messages <span class="nav-message-count" data-message-count>{{ auth()->user()->unreadNotifications()->count() ?: '' }}</span></a>
                <form method="POST" action="{{ route('driver.logout') }}" class="nav-logout-form">@csrf<button type="submit">Sign out</button></form>
            @elseif (!auth()->check())
                <a class="{{ request()->routeIs('dispatch.login') ? 'on' : '' }}" href="{{ route('dispatch.login') }}">Staff login</a>
                <a class="{{ request()->routeIs('driver.login') ? 'on' : '' }}" href="{{ route('driver.login') }}">Driver login</a>
            @endif
            @if (auth()->check() && config('services.firebase.web.api_key') && config('services.firebase.web.vapid_key'))
                <button class="nav-push-button" type="button" data-enable-push>Enable push</button>
            @endif
            <a class="{{ request()->routeIs('contact') ? 'on' : '' }}" href="{{ route('contact') }}">Contact</a>
        </nav>
    </div>
</header>

@if (session('status') || session('error'))
    <div class="wrap flash-wrap">
        @if (session('status')) <div class="flash success" role="status">{{ session('status') }}</div> @endif
        @if (session('error')) <div class="flash error" role="alert">{{ session('error') }}</div> @endif
    </div>
@endif

<main>@yield('content')</main>

<dialog class="load-modal confirm-modal" id="site-confirm-dialog" aria-labelledby="confirm-title">
    <div class="modal-shell confirm-shell">
        <div class="modal-top"><div><p class="eyebrow">ROSEWELL SECURITY CHECK</p><h2 id="confirm-title">Confirm action</h2><p class="note" id="confirm-message">Please confirm this action.</p></div><button class="modal-close" type="button" data-confirm-cancel aria-label="Close dialog">×</button></div>
        <div class="modal-footer confirm-footer"><button class="btn alt" type="button" data-confirm-cancel>Go back</button><button class="btn danger" type="button" id="confirm-continue">Yes, continue</button></div>
    </div>
</dialog>

<footer class="site-footer">
    <div class="wrap footer-inner">
        <div>Rosewell Logistics Inc. · 32 Rosewell Cres., Georgetown, ON L7G 0N3 · CVOR 214-937-338 · WSIB 9636622</div>
        <a href="mailto:dispatch@rosewelllogistics.com">dispatch@rosewelllogistics.com</a>
    </div>
</footer>
<script src="{{ asset('js/site.js') }}" defer></script>
<script>
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/service-worker.js').catch(() => {}));
}
</script>
@auth
<script src="{{ asset('js/messaging-global.js') }}" defer></script>
@if (config('services.firebase.web.api_key') && config('services.firebase.web.vapid_key'))
    @php
        $rosewellFirebaseWebConfig = [
            'apiKey' => config('services.firebase.web.api_key'),
            'authDomain' => config('services.firebase.web.auth_domain'),
            'projectId' => config('services.firebase.web.project_id'),
            'messagingSenderId' => config('services.firebase.web.messaging_sender_id'),
            'appId' => config('services.firebase.web.app_id'),
        ];

        $rosewellPushSubscribeUrl = auth()->user()->isDriver()
            ? route('driver.push.store')
            : route('dispatch.push.store');

        $rosewellPushUnsubscribeUrl = auth()->user()->isDriver()
            ? route('driver.push.destroy')
            : route('dispatch.push.destroy');
    @endphp
<script>
window.ROSEWELL_PUSH = {
    firebase: {{ \Illuminate\Support\Js::from($rosewellFirebaseWebConfig) }},
    vapidKey: {{ \Illuminate\Support\Js::from(config('services.firebase.web.vapid_key')) }},
    subscribeUrl: {{ \Illuminate\Support\Js::from($rosewellPushSubscribeUrl) }},
    unsubscribeUrl: {{ \Illuminate\Support\Js::from($rosewellPushUnsubscribeUrl) }},
    csrf: {{ \Illuminate\Support\Js::from(csrf_token()) }}
};
</script>
<script src="https://www.gstatic.com/firebasejs/10.13.2/firebase-app-compat.js" defer></script>
<script src="https://www.gstatic.com/firebasejs/10.13.2/firebase-messaging-compat.js" defer></script>
<script src="{{ asset('js/push-notifications.js') }}" defer></script>
@endif
@endauth
@stack('scripts')
</body>
</html>
