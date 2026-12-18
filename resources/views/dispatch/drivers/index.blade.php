@extends('layouts.site')
@section('title', 'Driver accounts')
@push('head')<meta name="robots" content="noindex,nofollow">@endpush
@section('content')
<section class="section"><div class="wrap dispatch-wrap">
    <div class="dispatch-heading"><div><p class="eyebrow">ADMINISTRATION</p><h1 class="page-title">Driver accounts</h1><p class="lead">Create driver portal logins and manage optional SMS/WhatsApp notification consent.</p></div><a class="btn alt" href="{{ route('dispatch.index') }}">← Back to dispatch</a></div>
    @if ($errors->any())<div class="flash error"><strong>Please check:</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <div class="card staff-create-card"><div><p class="eyebrow">NEW DRIVER</p><h2>Create driver portal account</h2><p class="note">The driver name should match the name used in the dispatch board. Phone notifications stay off until the driver has agreed to receive them.</p></div>
        <form method="POST" action="{{ route('dispatch.drivers.store') }}" class="form-grid staff-form">@csrf
            <div><label>Driver display name</label><input name="driver_name" value="{{ old('driver_name') }}" required maxlength="160"></div>
            <div><label>Login email</label><input name="email" type="email" value="{{ old('email') }}" required></div>
            <div><label>Mobile number (E.164)</label><input name="phone_e164" value="{{ old('phone_e164') }}" placeholder="+14165551234"></div>
            <div><label>WhatsApp number (E.164)</label><input name="whatsapp_phone_e164" value="{{ old('whatsapp_phone_e164') }}" placeholder="+14165551234"></div>
            <div><label>Temporary password</label><input name="password" type="password" minlength="12" autocomplete="new-password" required></div>
            <div><label>Confirm password</label><input name="password_confirmation" type="password" minlength="12" autocomplete="new-password" required></div>
            <div class="full driver-consent-fields">
                <label class="checkbox-label"><input type="checkbox" name="sms_opt_in" value="1" @checked(old('sms_opt_in'))> Driver has agreed to receive SMS notifications</label>
                <label class="checkbox-label"><input type="checkbox" name="whatsapp_opt_in" value="1" @checked(old('whatsapp_opt_in'))> Driver has agreed to receive WhatsApp notifications</label>
            </div>
            <div class="form-actions staff-submit"><button class="btn" type="submit">Create driver account</button></div>
        </form>
    </div>
    <div class="staff-list-heading"><div><p class="eyebrow">DRIVER DIRECTORY</p><h2>Existing drivers</h2></div><span class="pill">{{ $drivers->total() }} driver(s)</span></div>
    <form method="GET" action="{{ route('dispatch.drivers.index') }}" class="driver-directory-search card">
        <input type="search" name="search" value="{{ request('search') }}" placeholder="Search driver, email or phone…" aria-label="Search drivers">
        <select name="status" aria-label="Driver account status">
            <option value="">All statuses</option>
            <option value="active" @selected(request('status') === 'active')>Active</option>
            <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
        </select>
        <button class="btn small" type="submit">Search / Filter</button>
        <a class="btn alt small" href="{{ route('dispatch.drivers.index') }}">Reset</a>
    </form>
    <div class="staff-grid">
        @forelse ($drivers as $profile)
            <article class="card staff-card">
                <div class="staff-card-top"><div class="staff-avatar">{{ mb_strtoupper(mb_substr($profile->driver_name, 0, 1)) }}</div><div><h3>{{ $profile->driver_name }}</h3><p class="note">{{ $profile->user->email }}</p></div><span class="role-chip {{ $profile->active ? 'dispatcher' : 'user' }}">{{ $profile->active ? 'Active' : 'Inactive' }}</span></div>
                <form method="POST" action="{{ route('dispatch.drivers.update', $profile) }}" class="staff-edit-form">@csrf @method('PUT')
                    <div class="form-grid">
                        <div><label>Driver display name</label><input name="driver_name" value="{{ $profile->driver_name }}" required></div>
                        <div><label>Login email</label><input name="email" type="email" value="{{ $profile->user->email }}" required></div>
                        <div><label>Mobile number</label><input name="phone_e164" value="{{ $profile->phone_e164 }}" placeholder="+14165551234"></div>
                        <div><label>WhatsApp number</label><input name="whatsapp_phone_e164" value="{{ $profile->whatsapp_phone_e164 }}" placeholder="+14165551234"></div>
                        <div><label>New password (optional)</label><input name="password" type="password" minlength="12" autocomplete="new-password" placeholder="Leave blank to keep current"></div>
                        <div><label>Confirm new password</label><input name="password_confirmation" type="password" minlength="12" autocomplete="new-password"></div>
                        <div class="full driver-consent-fields">
                            <label class="checkbox-label"><input type="checkbox" name="sms_opt_in" value="1" @checked($profile->sms_opt_in)> SMS notification consent recorded</label>
                            <label class="checkbox-label"><input type="checkbox" name="whatsapp_opt_in" value="1" @checked($profile->whatsapp_opt_in)> WhatsApp notification consent recorded</label>
                            <label class="checkbox-label"><input type="checkbox" name="active" value="1" @checked($profile->active)> Driver account active</label>
                        </div>
                    </div>
                    <div class="staff-card-actions"><button class="btn small" type="submit">Save driver</button><a class="btn alt small" href="{{ route('dispatch.messages.index', ['driver_user_id' => $profile->user_id]) }}">Open messages</a>
                    @if ($profile->active)
                        <form method="POST" action="{{ route('dispatch.drivers.destroy', $profile) }}" data-confirm="Revoke this driver's login and deactivate the profile? Load and message history will be retained.">@csrf @method('DELETE')
                            <button class="btn danger small" type="submit">Deactivate / delete access</button>
                        </form>
                    @endif
                </div>
                </form>
            </article>
        @empty
            <div class="card empty-state">No driver accounts created yet.</div>
        @endforelse
    </div>
    <div class="pagination-wrap">{{ $drivers->links() }}</div>
</div></section>
@endsection
