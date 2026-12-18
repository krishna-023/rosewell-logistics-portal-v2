@extends('layouts.site')
@section('title', 'Driver portal login')
@section('content')
<section class="section"><div class="wrap login-wrap">
    <p class="eyebrow">ROSEWELL DRIVER ACCESS</p><h1 class="page-title">Driver portal</h1>
    <p class="lead">Sign in to receive dispatch updates, message your dispatch team and share pickup or delivery photos.</p>
    @if ($errors->any()) <div class="flash error" role="alert">{{ $errors->first() }}</div> @endif
    <form method="POST" action="{{ route('driver.login.submit') }}" class="card form-card login-card">
        @csrf
        <div class="form-grid one-col">
            <div><label for="email">Driver email address</label><input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="username" autofocus></div>
            <div><label for="password">Password</label><input id="password" name="password" type="password" required autocomplete="current-password"></div>
            <div><label class="checkbox-label"><input type="checkbox" name="remember" value="1"> Keep me signed in on this device</label></div>
            <div><button class="btn" type="submit">Sign in to driver portal</button></div>
        </div>
    </form>
    <p class="note">Driver accounts are created by Rosewell dispatch. Contact dispatch if you need login assistance.</p>
</div></section>
@endsection
