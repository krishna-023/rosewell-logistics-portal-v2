@extends('layouts.site')
@section('title', $mode === 'driver' ? 'Driver messages' : 'Dispatch messenger')
@push('head')<meta name="robots" content="noindex,nofollow">@endpush
@section('content')
<section class="section"><div class="wrap dispatch-wrap messaging-wrap">
    <div class="dispatch-heading"><div><p class="eyebrow">{{ $mode === 'driver' ? 'DRIVER PORTAL' : 'DISPATCH COMMUNICATIONS' }}</p><h1 class="page-title">{{ $mode === 'driver' ? 'Your messages' : 'Dispatch Messenger' }}</h1><p class="lead">{{ $mode === 'driver' ? 'Message Rosewell dispatch and share pickup or delivery updates.' : 'Shared dispatch inbox: every admin and dispatcher can see all driver conversations. Each staff member has their own unread count.' }}</p></div>
        @if ($mode === 'staff')<div class="heading-actions"><a class="btn alt" href="{{ route('dispatch.index') }}">← Dispatch board</a>@if (auth()->user()->isAdmin())<a class="btn alt" href="{{ route('dispatch.drivers.index') }}">Manage drivers</a>@endif</div>@else<a class="btn alt" href="{{ route('driver.messages.index') }}">Refresh messages</a>@endif
    </div>

    @if ($mode === 'staff')
        <div class="card messaging-start-card">
            <div><p class="eyebrow">START A CONVERSATION</p><h2>Message a driver</h2><p class="note">Choose a driver and optionally attach the conversation to a load.</p></div>
            @if ($drivers->isEmpty())
                <p class="note">No active driver accounts yet. Ask an administrator to create driver accounts first.</p>
            @else
                <form method="POST" action="{{ route('dispatch.messages.start') }}" class="form-grid messaging-start-form">@csrf
                    <div><label for="message-driver">Driver</label><select id="message-driver" name="driver_user_id" required><option value="">Select driver</option>@foreach ($drivers as $driver)<option value="{{ $driver->user_id }}" @selected(old('driver_user_id', request('driver_user_id', $suggestedDriverUserId)) == $driver->user_id)>{{ $driver->driver_name }} · Login: {{ $driver->user->email }}</option>@endforeach</select></div>
                    <div><label for="message-load">Related load (optional)</label><select id="message-load" name="dispatch_load_id"><option value="">General conversation</option>@foreach ($loads as $load)<option value="{{ $load->id }}" @selected(old('dispatch_load_id', $selectedLoad?->id) == $load->id)>{{ $load->load_number ?: 'No load number' }} · {{ $load->driver ?: 'Unassigned' }} · {{ $load->work_day?->format('M j, Y') }}</option>@endforeach</select></div>
                    <div><label for="message-subject">Subject (optional)</label><input id="message-subject" name="subject" value="{{ old('subject') }}" maxlength="190" placeholder="Pickup instructions, POD, return load…"></div>
                    <div class="form-actions"><button class="btn" type="submit">Open conversation</button></div>
                </form>
            @endif
        </div>
    @endif

    @if ($mode === 'staff')
        <form method="GET" action="{{ route('dispatch.messages.index') }}" class="inbox-toolbar card">
            <input type="search" name="search" value="{{ request('search') }}" placeholder="Search driver, email, load number or message…" aria-label="Search conversations">
            <select name="filter" aria-label="Filter conversations">
                <option value="">All active conversations</option>
                <option value="unread" @selected(request('filter') === 'unread')>Unread</option>
                <option value="load" @selected(request('filter') === 'load')>Load conversations</option>
                <option value="general" @selected(request('filter') === 'general')>General conversations</option>
                @if (auth()->user()->isAdmin())<option value="archived" @selected(request('filter') === 'archived')>Archived</option>@endif
            </select>
            <button class="btn small" type="submit">Search / Filter</button>
            <a class="btn alt small" href="{{ route('dispatch.messages.index') }}">Reset</a>
        </form>
        <form id="bulk-conversations" method="POST" action="{{ request('filter') === 'archived' ? route('dispatch.messages.bulk-restore') : route('dispatch.messages.bulk-archive') }}" data-confirm="{{ request('filter') === 'archived' ? 'Restore the selected conversations?' : 'Archive the selected conversations? Their messages and attachments will be retained.' }}">
            @csrf
            <div class="bulk-toolbar inbox-bulk-toolbar">
                <strong>Selected conversations</strong>
                @if (request('filter') !== 'archived')
                    <button class="btn danger small" type="submit">Archive selected</button>
                @elseif (auth()->user()->isAdmin())
                    <button class="btn small" type="submit">Restore selected</button>
                @else
                    <span class="note">Only administrators can restore archived conversations.</span>
                @endif
                <span class="note">Archiving hides conversations from the staff active inbox; message history remains retained.</span>
            </div>
        </form>
    @endif

    <div class="messaging-list-heading"><div><p class="eyebrow">CONVERSATIONS</p><h2>{{ $mode === 'driver' ? 'Dispatch team' : (request('filter') === 'archived' ? 'Archived conversations' : 'Driver conversations') }}</h2></div><span class="pill">{{ $conversations->total() }} conversation(s)</span></div>
    <div class="conversation-list">
        @forelse ($conversations as $conversation)
            @php($driverName = $conversation->driver?->driverProfile?->driver_name ?? $conversation->driver?->name ?? 'Driver')
            @php($last = $conversation->lastMessage)
            @php($unread = (int) ($conversation->unread_count ?? 0))
            <div class="conversation-card-wrap">
            @if ($mode === 'staff')<label class="conversation-select"><input type="checkbox" name="conversation_ids[]" value="{{ $conversation->id }}" form="bulk-conversations" aria-label="Select conversation with {{ $driverName }}"></label>@endif
            <a class="conversation-card card" href="{{ $mode === 'driver' ? route('driver.messages.show', $conversation) : route('dispatch.messages.show', $conversation) }}">
                <div class="conversation-avatar">{{ mb_strtoupper(mb_substr($mode === 'driver' ? 'R' : $driverName, 0, 1)) }}</div>
                <div class="conversation-main"><div class="conversation-title-row"><h3>{{ $mode === 'driver' ? 'Rosewell Dispatch' : $driverName }}</h3><time>{{ ($conversation->last_message_at ?? $conversation->created_at)?->diffForHumans() }}</time></div>
                    <p class="conversation-context">{{ $conversation->dispatchLoad?->load_number ? 'Load '.$conversation->dispatchLoad->load_number : ($conversation->subject ?: 'General dispatch conversation') }}</p>
                    @if ($mode === 'staff' && $conversation->driver?->email)
                        <p class="conversation-username">Login username: <strong>{{ $conversation->driver->email }}</strong></p>
                    @endif
                    <p class="conversation-preview">{{ $last?->body ? \Illuminate\Support\Str::limit($last->body, 115) : ($last?->attachment_name ? '📎 '.$last->attachment_name : 'No messages yet — open to start chatting.') }}</p>
                </div>
                @if ($unread > 0)<span class="unread-count">{{ $unread > 99 ? '99+' : $unread }}</span>@endif
            </a>
            </div>
        @empty
            <div class="card empty-state">{{ $mode === 'driver' ? 'No messages yet. Rosewell dispatch will contact you here.' : 'No conversations yet. Start one using the form above.' }}</div>
        @endforelse
    </div>
    <div class="pagination-wrap">{{ $conversations->links() }}</div>

    @if ($mode === 'staff')
        <section class="driver-directory-section" aria-labelledby="driver-directory-title">
            <div class="messaging-list-heading">
                <div><p class="eyebrow">COMPANY DIRECTORY</p><h2 id="driver-directory-title">All drivers and login usernames</h2><p class="note">Inactive accounts remain visible for history. Only active drivers can start a new chat.</p></div>
                <span class="pill">{{ $driverDirectory->total() }} driver account(s)</span>
            </div>
            <form method="GET" action="{{ route('dispatch.messages.index') }}" class="driver-directory-search">
                <input type="search" name="driver_search" value="{{ request('driver_search') }}" placeholder="Search driver name, username or email" aria-label="Search driver directory">
                <button class="btn small" type="submit">Search drivers</button>
                <a class="btn alt small" href="{{ route('dispatch.messages.index') }}">Reset</a>
            </form>
            <div class="driver-directory-grid">
                @forelse ($driverDirectory as $profile)
                    <article class="driver-directory-card card">
                        <div class="driver-directory-avatar">{{ mb_strtoupper(mb_substr($profile->driver_name ?: $profile->user?->name ?: 'D', 0, 1)) }}</div>
                        <div class="driver-directory-main">
                            <div class="driver-directory-title"><strong>{{ $profile->driver_name }}</strong><span class="role-chip {{ $profile->active ? 'dispatcher' : 'user' }}">{{ $profile->active ? 'Active' : 'Inactive' }}</span></div>
                            <p class="driver-directory-login"><span>Login username</span><strong>{{ $profile->user?->email ?? 'Account unavailable' }}</strong></p>
                            <p class="driver-directory-login"><span>Account name</span><strong>{{ $profile->user?->name ?? '—' }}</strong></p>
                        </div>
                        @if ($profile->active && $profile->user)
                            <form method="POST" action="{{ route('dispatch.messages.start') }}" class="driver-directory-action">@csrf
                                <input type="hidden" name="driver_user_id" value="{{ $profile->user_id }}">
                                <button class="btn alt small" type="submit">Open chat</button>
                            </form>
                        @else
                            <span class="note driver-inactive-note">Chat disabled</span>
                        @endif
                    </article>
                @empty
                    <div class="card empty-state">No driver accounts match this search.</div>
                @endforelse
            </div>
            <div class="pagination-wrap">{{ $driverDirectory->links() }}</div>
        </section>
    @endif
</div></section>
@endsection
