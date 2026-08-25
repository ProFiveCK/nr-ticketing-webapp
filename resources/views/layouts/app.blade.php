<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Department of Finance - Naoero Helpdesk' }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
    <header class="topbar">
        <a class="brand" href="{{ route('portal.home') }}">
            <img src="{{ asset('brand/finance-naoero-crest.png') }}" alt="Department of Finance crest">
            <span>
                <strong>Department of Finance - Naoero</strong>
                <small>In-house Support Ticketing</small>
            </span>
        </a>
        <nav>
            <a href="{{ route('portal.ticket.create') }}">Submit ticket</a>
            @auth
                <a href="{{ route('agent.dashboard') }}">Workspace</a>
                @if(auth()->user()->isAdmin())
                    <a href="{{ route('admin.settings') }}">Settings</a>
                @endif
                <form method="post" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit">Logout</button>
                </form>
            @else
                <a href="{{ route('login') }}">Agent login</a>
            @endauth
        </nav>
    </header>

    <main class="page">
        @if(session('status'))
            <div class="notice">{{ session('status') }}</div>
        @endif
        @if($errors->any())
            <div class="alert">
                <strong>Check the form and try again.</strong>
                <ul>
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @yield('content')
    </main>
    <script>
        (() => {
            if (window.location.pathname !== '/admin/settings') return;

            const key = 'finance-helpdesk-settings-scroll';
            const stored = sessionStorage.getItem(key);

            if (stored) {
                sessionStorage.removeItem(key);
                requestAnimationFrame(() => window.scrollTo(0, Number(stored)));
            }

            document.addEventListener('submit', () => {
                sessionStorage.setItem(key, String(window.scrollY));
            }, true);
        })();
    </script>
</body>
</html>
