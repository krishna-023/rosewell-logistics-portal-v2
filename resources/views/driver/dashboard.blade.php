@extends('layouts.site')
@section('title', 'My driver dashboard')
@push('head')
<meta name="robots" content="noindex,nofollow">
@endpush
@section('content')
<section class="section driver-dashboard-section">
    <div class="wrap driver-dashboard">
        <div class="driver-welcome">
            <div>
                <p class="eyebrow">ROSEWELL DRIVER PORTAL</p>
                <h1 class="page-title">Welcome, {{ $profile->driver_name }}</h1>
                <p class="lead">Your assigned loads, dispatch messages and location-sharing controls.</p>
            </div>
            <div class="driver-app-actions">
                <button class="btn alt" type="button" id="install-driver-app" hidden>Install app</button>
                @if (config('services.firebase.web.api_key') && config('services.firebase.web.vapid_key'))
                    <button class="btn alt" type="button" data-enable-push>Enable push notifications</button>
                @endif
            </div>
        </div>

        <div class="driver-stat-grid">
            <article class="driver-stat-card"><span>Assigned loads</span><strong>{{ $stats['assigned'] }}</strong></article>
            <article class="driver-stat-card"><span>Upcoming</span><strong>{{ $stats['upcoming'] }}</strong></article>
            <article class="driver-stat-card"><span>In transit</span><strong>{{ $stats['in_transit'] }}</strong></article>
            <article class="driver-stat-card"><span>Delivered</span><strong>{{ $stats['delivered'] }}</strong></article>
        </div>

        <div class="driver-location-card">
            <div class="driver-location-copy">
                <p class="eyebrow">OPTIONAL GPS SHARING</p>
                <h2>Share your live location with dispatch</h2>
                <p>Location sharing is off until you turn it on. Dispatch can see your latest location while sharing is active. Keep this page open for regular updates; your phone may pause tracking when the browser is in the background.</p>
                <p class="driver-location-state" id="driver-location-state" role="status">
                    {{ $location?->sharing_enabled ? 'Sharing is enabled. Resume GPS updates if this page was reopened.' : 'Location sharing is currently off.' }}
                </p>
            </div>
            <div class="driver-location-actions">
                <button class="btn" type="button" id="start-location-sharing">Start sharing</button>
                <button class="btn danger" type="button" id="stop-location-sharing" {{ $location?->sharing_enabled ? '' : 'disabled' }}>Stop sharing</button>
            </div>
        </div>

        <div class="driver-loads-heading">
            <div><p class="eyebrow">YOUR ASSIGNMENTS</p><h2>My loads</h2></div>
            <a class="btn alt small" href="{{ route('driver.messages.index') }}">Open dispatch messages</a>
        </div>

        <div class="driver-load-list">
            @forelse ($loads as $load)
                <article class="driver-load-card">
                    <div class="driver-load-top">
                        <div>
                            <span class="driver-load-number">{{ $load->load_number ?: 'Load #'.$load->id }}</span>
                            <span class="driver-load-company">{{ $load->company }}</span>
                        </div>
                        <span class="driver-load-status">{{ $load->status ?: 'Pending' }}</span>
                    </div>
                    <div class="driver-route-grid">
                        <div><span class="route-label">PICKUP</span><strong>{{ $load->pickup ?: 'Not provided' }}</strong></div>
                        <div><span class="route-label">DELIVERY</span><strong>{{ $load->delivery ?: 'Not provided' }}</strong></div>
                    </div>
                    <div class="driver-load-bottom">
                        <span>{{ $load->work_day?->format('D, M j, Y') }} @if($load->sequence) · Ref {{ $load->sequence }} @endif</span>
                        <a class="btn small" href="{{ route('driver.loads.show', $load) }}">View load details</a>
                    </div>
                </article>
            @empty
                <div class="card empty-state driver-empty-state">
                    <h3>No loads assigned yet</h3>
                    <p>When dispatch assigns a load to your driver account, it will appear here. If you believe a load is missing, contact dispatch.</p>
                    <a class="btn alt" href="{{ route('driver.messages.index') }}">Contact dispatch</a>
                </div>
            @endforelse
        </div>
        <div class="pagination-wrap">{{ $loads->links() }}</div>
    </div>
</section>
@push('scripts')
<script src="{{ asset('js/driver-tracking.js') }}" defer></script>
<script src="{{ asset('js/pwa-install.js') }}" defer></script>
@endpush
@endsection
