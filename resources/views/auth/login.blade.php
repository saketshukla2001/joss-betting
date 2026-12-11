@extends('layouts.auth')

@section('title', 'Sign in')

@section('content')
    <h1>Sign in</h1>

    @include('partials.errors')

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <div class="field">
            <label for="username">Username</label>
            <input class="input" id="username" name="username" type="text" value="{{ old('username') }}" placeholder="Login ID" required autofocus autocomplete="username">
        </div>

        <div class="field">
            <label for="password">Password</label>
            <input class="input" id="password" name="password" type="password" placeholder="Password" required autocomplete="current-password">
        </div>

        <button class="btn btn--primary btn--block mt-20" type="submit">Sign in</button>
    </form>

    @if(app()->environment('local'))
        <div class="demo-creds">
            <div class="demo-creds__title">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/></svg>
                Login details
            </div>
            <div class="demo-row">
                <span>Admin · <code>admin</code> / <code>AD72KM</code></span>
                <button type="button" data-fill-username="admin" data-fill-password="AD72KM">Use</button>
            </div>
            <div class="demo-row">
                <span>Client · <code>demo</code> / <code>CL93PX</code></span>
                <button type="button" data-fill-username="demo" data-fill-password="CL93PX">Use</button>
            </div>
            <div class="demo-row">
                <span>Agent · <code>agent1</code> / <code>AG48NQ</code></span>
                <button type="button" data-fill-username="agent1" data-fill-password="AG48NQ">Use</button>
            </div>
            <div class="demo-row">
                <span>Agent · <code>agent2</code> / <code>AG65RT</code></span>
                <button type="button" data-fill-username="agent2" data-fill-password="AG65RT">Use</button>
            </div>
        </div>
    @endif
@endsection
