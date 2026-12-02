@php
    $pageTitle = isset($header) ? trim(strip_tags((string) $header)) : null;
    $nav = [
        ['route' => 'dashboard', 'match' => 'dashboard', 'icon' => 'monitor_heart', 'label' => 'Control room'],
        ['route' => 'mechanics.index', 'match' => 'mechanics.index', 'icon' => 'category', 'label' => 'Mechanic catalogue'],
        ['route' => 'mechanics.deployments', 'match' => 'mechanics.deployments', 'icon' => 'rocket_launch', 'label' => 'Our deployments'],
    ];
    $pointsNav = [
        ['route' => 'admin.points.redemptions', 'match' => 'admin.points.redemptions*', 'icon' => 'redeem', 'label' => 'Redemption queue'],
        ['route' => 'admin.points.approvals', 'match' => 'admin.points.approvals*', 'icon' => 'fact_check', 'label' => 'Pending approval'],
        ['route' => 'admin.points.rules', 'match' => 'admin.points.rules*', 'icon' => 'rule', 'label' => 'Reward rules'],
        ['route' => 'admin.points.rewards', 'match' => 'admin.points.rewards*', 'icon' => 'sell', 'label' => 'Rewards catalogue'],
        ['route' => 'admin.points.ledger', 'match' => 'admin.points.ledger', 'icon' => 'receipt_long', 'label' => 'Ledger explorer'],
        ['route' => 'admin.points.abuse', 'match' => 'admin.points.abuse', 'icon' => 'policy', 'label' => 'Abuse signals'],
        ['route' => 'admin.points.audit', 'match' => 'admin.points.audit', 'icon' => 'history', 'label' => 'Audit log'],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="color-scheme" content="dark">
    <title>{{ $pageTitle ? $pageTitle.' · ' : '' }}Dot.Dopemine</title>
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans+Condensed:wght@500;600&family=IBM+Plex+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/css/control-room.css', 'resources/js/app.js'])
    @livewireStyles
    {{-- No stand-alone Alpine here: Livewire 3 bundles and starts its own (@livewireScripts). A second copy
         replaces window.Alpine and breaks every Livewire re-render ('Alpine.cloneNode is not a function'). --}}
</head>
<body class="cr">
    <a href="#main" class="cr-skip">Skip to content</a>
    <x-banner />

    <aside class="cr-rail" aria-label="Dot.Dopemine">
        <a href="{{ route('dashboard') }}" class="cr-brand">
            <img src="{{ asset('images/logo.png') }}" alt="" width="30" height="30">
            <span class="cr-brand-name">Dot.Dopemine</span>
        </a>

        <nav class="cr-nav" aria-label="Main">
            @foreach ($nav as $item)
                <a href="{{ route($item['route']) }}" @if (request()->routeIs($item['match'])) aria-current="page" @endif>
                    <span class="material-symbols-rounded" aria-hidden="true">{{ $item['icon'] }}</span>{{ $item['label'] }}
                </a>
            @endforeach
            @can('manage-points')
                <p class="cr-nav-group" id="nav-points">Dot Points</p>
                @foreach ($pointsNav as $item)
                    <a href="{{ route($item['route']) }}" @if (request()->routeIs($item['match'])) aria-current="page" @endif>
                        <span class="material-symbols-rounded" aria-hidden="true">{{ $item['icon'] }}</span>{{ $item['label'] }}
                    </a>
                @endforeach
            @endcan
            <p class="cr-nav-group">Account</p>
            <a href="{{ route('profile.show') }}" @if (request()->routeIs('profile.show')) aria-current="page" @endif>
                <span class="material-symbols-rounded" aria-hidden="true">manage_accounts</span>Profile and security
            </a>
            @if (Laravel\Jetstream\Jetstream::hasTeamFeatures() && Auth::user()?->currentTeam)
                <a href="{{ route('teams.show', Auth::user()->currentTeam->id) }}" @if (request()->routeIs('teams.show')) aria-current="page" @endif>
                    <span class="material-symbols-rounded" aria-hidden="true">group</span>Team settings
                </a>
            @endif
        </nav>

        @auth
            <div class="cr-who">
                <div style="min-width:0;">
                    <div class="cr-who-name">{{ Auth::user()->name }}</div>
                    <div class="cr-who-team">{{ Auth::user()->currentTeam->name ?? 'No team' }}</div>
                </div>
                @if (Laravel\Jetstream\Jetstream::hasTeamFeatures() && Auth::user()->allTeams()->count() > 1)
                    <details>
                        <summary>Switch team</summary>
                        @foreach (Auth::user()->allTeams() as $team)
                            <form method="POST" action="{{ route('current-team.update') }}">
                                @method('PUT')
                                @csrf
                                <input type="hidden" name="team_id" value="{{ $team->id }}">
                                <button type="submit" class="cr-linkbtn" @if (Auth::user()->isCurrentTeam($team)) aria-current="true" @endif>{{ $team->name }}</button>
                            </form>
                        @endforeach
                    </details>
                @endif
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="cr-linkbtn">Sign out</button>
                </form>
            </div>
        @endauth
    </aside>

    <header class="cr-bar">
        <div class="cr-bar-title">{{ $header ?? 'Dot.Dopemine' }}</div>
        @auth
            <span class="cr-bar-team"><span class="sr-only">Current team: </span>{{ Auth::user()->currentTeam->name ?? 'No team' }}</span>
        @endauth
    </header>

    <div class="cr-main">
        <main id="main" tabindex="-1">{{ $slot }}</main>
    </div>

    @stack('modals')
    @livewireScripts
</body>
</html>
