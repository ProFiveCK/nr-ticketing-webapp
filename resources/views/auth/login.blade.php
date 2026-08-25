@extends('layouts.app')

@section('content')
<section class="login-shell">
    <div class="login-card panel">
        <img src="{{ asset('brand/finance-naoero-crest.png') }}" alt="Department of Finance crest">
        <div class="section-heading compact-heading">
            <p class="eyebrow">Staff access</p>
            <h1>Agent login</h1>
        </div>
        <form method="post" action="{{ route('login.store') }}" class="stack compact-form">
            @csrf
            <label>Email <input type="email" name="email" value="{{ old('email', 'admin@finance.gov.nr') }}" required></label>
            <label>Password <input type="password" name="password" required></label>
            <label class="check"><input type="checkbox" name="remember" value="1"> Remember this device</label>
            <button class="button primary" type="submit">Login</button>
        </form>
    </div>
</section>
@endsection
