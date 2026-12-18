@extends('layouts.site')
@section('title', 'Live driver tracking')
@push('head')
<meta name="robots" content="noindex,nofollow">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
@endpush
@section('content')
<section class="section">
    <div class="wrap dispatch-wrap">
        <div class="dispatch-heading">
            <div><p class="eyebrow">FLEET OPERATIONS</p><h1 class="page-title">Live driver tracking</h1><p class="lead">Latest GPS positions shared by active drivers. Location sharing is controlled by each driver.</p></div>
            <a class="btn alt" href="{{ route('dispatch.index') }}">← Back to dispatch</a>
        </div>
        <div class="tracking-toolbar">
            <div><strong id="tracking-count">Loading driver locations…</strong><p class="note">Map refreshes every 15 seconds. A stale marker means the driver's phone has not sent a recent update.</p></div>
            <button type="button" class="btn alt small" id="refresh-driver-map">Refresh map</button>
        </div>
        <div id="driver-tracking-map" class="driver-tracking-map" data-locations-url="{{ route('dispatch.tracking.locations') }}" aria-label="Map of drivers who are sharing their location"></div>
        <div id="tracking-driver-list" class="tracking-driver-list"></div>
        <p class="tracking-attribution">Map data © OpenStreetMap contributors. GPS updates depend on driver permission, device settings, network coverage and the browser remaining active.</p>
    </div>
</section>
@endsection
@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script src="{{ asset('js/dispatch-tracking.js') }}" defer></script>
@endpush
