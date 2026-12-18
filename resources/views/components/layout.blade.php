@props(['title' => null])
@use('App\Enums\Role')
@php
    $user = auth()->user();
    $links = match (true) {
        $user === null => [],
        $user->hasRole(Role::Customer) => [['home', 'Services', ['home', 'services.*', 'availability']], ['bookings.index', 'My bookings', ['bookings.*']]],
        $user->hasRole(Role::Employee) => [['employee.dashboard', 'Appointments', ['employee.dashboard', 'bookings.show']], ['employee.schedule', 'My schedule', ['employee.schedule']]],
        default => [], // administrators get the sidebar below instead
    };
    // Admin panel navigation, grouped by what the admin is doing.
    $adminNav = $user?->hasRole(Role::Admin) ? [
        null => [['admin.dashboard', 'Overview', ['admin.dashboard']]],
        'Daily work' => [
            ['admin.bookings.index', 'Bookings', ['admin.bookings.*', 'bookings.show']],
            ['admin.customers.index', 'Customers', ['admin.customers.*']],
        ],
        'Setup' => [
            ['admin.services.index', 'Services', ['admin.services.*']],
            ['admin.employees.index', 'Employees', ['admin.employees.*']],
            ['admin.admins.index', 'Administrators', ['admin.admins.*']],
        ],
        'Insight' => [
            ['admin.reports', 'Reports', ['admin.reports']],
            ['admin.ratings', 'Ratings', ['admin.ratings']],
            ['admin.audit', 'Audit log', ['admin.audit']],
        ],
    ] : null;
    $needOutcome = $adminNav ? \App\Models\Booking::where('status', \App\Enums\BookingStatus::Confirmed)->where('ends_at_utc', '<=', now('UTC'))->count() : 0;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#1d5242">
    <meta name="description" content="Book, reschedule and manage appointments online.">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <title>{{ $title ? $title.' – ' : '' }}{{ config('app.name') }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen flex-col bg-stone-50 text-stone-900 antialiased">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-10 focus:rounded-lg focus:bg-white focus:px-3 focus:py-2">Skip to content</a>

    <header class="border-b border-stone-200 bg-white">
        <nav @class(['mx-auto flex flex-wrap items-center justify-between gap-x-6 gap-y-3 px-4 py-3', 'max-w-5xl' => ! $adminNav, 'max-w-7xl' => $adminNav]) aria-label="Main">
            <a href="{{ route($adminNav ? 'admin.dashboard' : 'home') }}" class="flex items-center gap-2 font-display text-xl font-bold tracking-tight text-stone-900">
                <span class="grid size-8 place-items-center rounded-lg bg-teal-700 text-white" aria-hidden="true">
                    <svg viewBox="0 0 20 20" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="3" y="4" width="14" height="13" rx="2"/><path d="M3 8h14M7 2.5v3M13 2.5v3"/><circle cx="13" cy="12.5" r="1.2" fill="#f1b54a" stroke="none"/></svg>
                </span>
                {{ config('app.name') }}
            </a>
            <ul class="flex flex-wrap items-center gap-1 text-sm font-medium">
                @foreach ($links as [$route, $label, $patterns])
                    @php($active = request()->routeIs(...$patterns))
                    <li>
                        <a href="{{ route($route) }}" @if ($active) aria-current="page" @endif
                            @class(['rounded-full px-3 py-1.5 transition-colors', 'bg-teal-50 text-teal-800' => $active, 'text-stone-700 hover:bg-stone-100' => ! $active])>{{ $label }}</a>
                    </li>
                @endforeach
                @auth
                    <li class="ml-1 border-l border-stone-200 pl-2">
                        <a href="{{ route('profile.edit') }}" class="flex items-center gap-2 rounded-full py-1 pr-2 pl-1 text-stone-700 hover:bg-stone-100" title="Your profile">
                            <span class="grid size-7 place-items-center rounded-full bg-stone-200 text-xs font-bold text-stone-800" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                            <span class="max-w-32 truncate">{{ $user->name }}</span>
                        </a>
                    </li>
                    <li>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="rounded-full px-3 py-1.5 text-stone-700 hover:bg-stone-100">Log out</button>
                        </form>
                    </li>
                @else
                    <li><a href="{{ route('login') }}" class="rounded-full px-3 py-1.5 text-stone-700 hover:bg-stone-100">Log in</a></li>
                    <li><a href="{{ route('register') }}" class="btn btn-primary btn-sm">Create account</a></li>
                @endauth
            </ul>
        </nav>
    </header>

    <div @class(['mx-auto w-full flex-1 px-4', 'max-w-5xl' => ! $adminNav, 'max-w-7xl lg:grid lg:grid-cols-[13rem_minmax(0,1fr)] lg:gap-10' => $adminNav])>
    @if ($adminNav)
        <nav aria-label="Admin" class="-mx-4 border-b border-stone-200 bg-white px-4 lg:mx-0 lg:border-0 lg:bg-transparent lg:px-0 lg:py-12">
            <div class="flex overflow-x-auto lg:sticky lg:top-6 lg:block lg:overflow-visible">
                @foreach ($adminNav as $group => $items)
                    @if ($group)<p class="hidden px-3 pt-5 pb-1 text-xs font-semibold text-stone-600 lg:block">{{ $group }}</p>@endif
                    <ul class="flex shrink-0 gap-1 py-2 lg:flex-col lg:py-0">
                        @foreach ($items as [$route, $label, $patterns])
                            @php($active = request()->routeIs(...$patterns))
                            <li>
                                <a href="{{ route($route) }}" @if ($active) aria-current="page" @endif
                                    @class(['flex items-center justify-between gap-3 whitespace-nowrap rounded-lg px-3 py-2 text-sm', 'bg-teal-50 font-semibold text-teal-800' => $active, 'text-stone-700 hover:bg-stone-100' => ! $active])>
                                    {{ $label }}
                                    @if ($route === 'admin.dashboard' && $needOutcome > 0)
                                        <span class="rounded-full bg-honey px-2 text-xs font-bold text-stone-900">{{ $needOutcome }}<span class="sr-only"> {{ Str::plural('booking', $needOutcome) }} need an outcome</span></span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endforeach
            </div>
        </nav>
    @endif
    <main id="main" class="min-w-0 py-8 sm:py-12">
        @if (session('status'))
            <div role="status" class="mb-6 flex items-start gap-3 rounded-xl border border-teal-200 bg-teal-50 px-4 py-3 text-teal-900">
                <svg viewBox="0 0 20 20" class="mt-0.5 size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="10" cy="10" r="8"/><path d="m6.5 10 2.5 2.5 4.5-5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <span>{{ session('status') }}</span>
            </div>
        @endif
        @if (session('error'))
            <div role="alert" class="mb-6 flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-red-900">
                <svg viewBox="0 0 20 20" class="mt-0.5 size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="10" cy="10" r="8"/><path d="M10 6v5M10 14h.01" stroke-linecap="round"/></svg>
                <span>{{ session('error') }}</span>
            </div>
        @endif

        {{ $slot }}
    </main>
    </div>

    <footer class="border-t border-stone-200 bg-white">
        <p @class(['mx-auto px-4 py-5 text-xs text-stone-600', 'max-w-5xl' => ! $adminNav, 'max-w-7xl' => $adminNav])>All times are shown in Riga time ({{ config('booking.timezone') }}).</p>
    </footer>
</body>
</html>
