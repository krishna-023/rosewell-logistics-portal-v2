@extends('layouts.site')
@section('title', 'Load details')
@push('head')<meta name="robots" content="noindex,nofollow">@endpush
@section('content')
<section class="section">
    <div class="wrap driver-dashboard">
        <div class="driver-detail-heading">
            <div><p class="eyebrow">YOUR ASSIGNED LOAD</p><h1 class="page-title">{{ $load->load_number ?: 'Load #'.$load->id }}</h1><p class="lead">{{ $load->company }}</p></div>
            <a class="btn alt" href="{{ route('driver.dashboard') }}">← Back to my loads</a>
        </div>
        <article class="driver-detail-card">
            <div class="driver-detail-status"><span>Current dispatch status</span><strong>{{ $load->status ?: 'Pending' }}</strong></div>
            <div class="driver-detail-grid">
                <div><span>Work day</span><strong>{{ $load->work_day?->format('l, F j, Y') ?: 'Not provided' }}</strong></div>
                <div><span>Dispatch reference</span><strong>{{ $load->sequence ?: 'Not provided' }}</strong></div>
                <div><span>Pickup location</span><strong>{{ $load->pickup ?: 'Not provided' }}</strong></div>
                <div><span>Delivery location</span><strong>{{ $load->delivery ?: 'Not provided' }}</strong></div>
            </div>
            @if ($load->driver_instructions)
                <div class="driver-instructions"><h2>Instructions for this load</h2><p>{{ $load->driver_instructions }}</p></div>
            @endif
            <div class="driver-detail-actions">
                @if ($conversation)
                    <a class="btn" href="{{ route('driver.messages.show', $conversation) }}">Message dispatch about this load</a>
                @else
                    <a class="btn" href="{{ route('driver.messages.index') }}">Open dispatch messages</a>
                @endif
                @if ($load->pickup)
                    <a class="btn alt" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query={{ urlencode($load->pickup) }}">Navigate to pickup</a>
                @endif
                @if ($load->delivery)
                    <a class="btn alt" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query={{ urlencode($load->delivery) }}">Navigate to delivery</a>
                @endif
            </div>
        </article>
    </div>
</section>
@endsection
