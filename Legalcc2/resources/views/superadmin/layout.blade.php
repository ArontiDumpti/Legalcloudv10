<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Panel') · Super Admin · LegalCloud</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600|instrument-serif:400" rel="stylesheet">
    <link rel="stylesheet" href="{{ mix('css/superadmin.css') }}">
</head>
<body class="@yield('body_class')">
@hasSection('shell')
    @yield('shell')
@else
    <div class="sa-shell">
        <aside class="sa-sidebar">
            <a class="sa-brand" href="{{ route('superadmin.dashboard') }}">
                <span class="sa-brand-mark">lc</span>
                <span>
                    <strong>LegalCloud</strong>
                    <small>Super Admin</small>
                </span>
            </a>
            <nav class="sa-nav">
                <a href="{{ route('superadmin.dashboard') }}" class="{{ request()->routeIs('superadmin.dashboard') ? 'is-active' : '' }}">Dashboard</a>
                <a href="{{ route('superadmin.tenants.index') }}" class="{{ request()->routeIs('superadmin.tenants.*') ? 'is-active' : '' }}">Tenants</a>
            </nav>
            <div class="sa-sidebar-foot">
                <div class="sa-user">
                    <strong>{{ auth('superadmin')->user()->name }}</strong>
                    <small>{{ auth('superadmin')->user()->email }}</small>
                </div>
                <form method="post" action="{{ route('superadmin.logout') }}">
                    @csrf
                    <button class="sa-link-btn" type="submit">Cerrar sesión</button>
                </form>
            </div>
        </aside>
        <main class="sa-main">
            @if (session('status'))
                <div class="sa-flash">{{ session('status') }}</div>
            @endif
            @yield('content')
        </main>
    </div>
@endif
</body>
</html>
