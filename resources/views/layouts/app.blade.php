@php
    $user = auth()->user();
    $role = $user->role;
    $rt = fn (string $name) => \Illuminate\Support\Facades\Route::has($role.'.'.$name);

    // [section title|null, [[route pattern, label, route name], ...]]
    $sections = match ($role) {
        'admin' => [
            [null, [['dashboard', 'Dashboard', 'dashboard']]],
            ['Payments', [['transactions.*', 'Transactions', 'transactions.index'], ['qr.*', 'QR codes', 'qr.index'], ['settlements.*', 'Settlements', 'settlements.index'], ['refunds.*', 'Refunds', 'refunds.index'], ['disputes.*', 'Disputes', 'disputes.index']]],
            ['Merchants', [['merchants.*', 'All merchants', 'merchants.index'], ['onboarding.*', 'Onboarding', 'onboarding.index']]],
            ['System', [['reports.*', 'Reports', 'reports.index'], ['staff.*', 'Users & roles', 'staff.index'], ['api-clients.*', 'API clients', 'api-clients.index'], ['audit.*', 'Audit log', 'audit.index']]],
        ],
        'staff' => [
            [null, [['dashboard', 'Dashboard', 'dashboard']]],
            ['Payments', [['transactions.*', 'Transactions', 'transactions.index'], ['qr.*', 'QR codes', 'qr.index'], ['settlements.*', 'Settlements', 'settlements.index'], ['refunds.*', 'Refunds', 'refunds.index'], ['disputes.*', 'Disputes', 'disputes.index']]],
            ['Merchants', [['merchants.*', 'All merchants', 'merchants.index'], ['onboarding.*', 'Onboard merchant', 'onboarding.index']]],
        ],
        'officer' => [
            [null, [['dashboard', 'Dashboard', 'dashboard'], ['exceptions.*', 'Exceptions', 'exceptions.index']]],
            ['Payments', [['transactions.*', 'Transactions', 'transactions.index'], ['qr.*', 'QR codes', 'qr.index'], ['settlements.*', 'Settlements', 'settlements.index'], ['refunds.*', 'Refunds', 'refunds.index'], ['disputes.*', 'Disputes', 'disputes.index']]],
            ['Merchants', [['merchants.*', 'All merchants', 'merchants.index']]],
        ],
        'accounts' => [
            [null, [['dashboard', 'Dashboard', 'dashboard']]],
            ['Payments', [['settlements.*', 'Settlements', 'settlements.index'], ['refunds.*', 'Refunds', 'refunds.index'], ['transactions.*', 'Transactions', 'transactions.index'], ['qr.*', 'QR codes', 'qr.index']]],
            ['Merchants', [['merchants.*', 'All merchants', 'merchants.index']]],
        ],
        'manager' => [
            [null, [['dashboard', 'Dashboard', 'dashboard']]],
            ['Merchants', [['applications.*', 'Applications', 'applications.index']]],
        ],
        'customer' => [
            [null, [['dashboard', 'Home', 'dashboard']]],
            ['Pay', [['pay.*', 'Scan & Pay', 'pay.index'], ['payments.*', 'Payment History', 'payments.index'], ['merchants.*', 'Saved Merchants', 'merchants.index']]],
            ['Accounts', [['accounts.*', 'Linked Accounts', 'accounts.index'], ['security.*', 'Limits & Security', 'security.index']]],
            ['Help', [['disputes.*', 'Disputes', 'disputes.index'], ['support.*', 'Support', 'support.index']]],
        ],
        default => [
            [null, [['dashboard', 'Dashboard', 'dashboard']]],
            ['Payments', [['qr.*', 'QR codes', 'qr.index'], ['transactions.*', 'Transactions', 'transactions.index'], ['settlements.*', 'Settlements', 'settlements.index'], ['refunds.*', 'Refunds', 'refunds.index'], ['disputes.*', 'Disputes', 'disputes.index']]],
            ['Account', [['profile.*', 'Business profile', 'profile.edit']]],
        ],
    };

    $pending = in_array($role, ['admin', 'staff', 'manager']) ? \App\Models\Merchant::where('status', 'pending')->count() : 0;
    $returned = in_array($role, ['admin', 'staff']) ? \App\Models\Merchant::where('status', 'returned')->where('onboarded_by', $user->id)->count() : 0;
    $todo = in_array($role, ['admin', 'accounts']) ? ['settlements.index' => \App\Models\Settlement::where('status', 'pending')->count(), 'refunds.index' => \App\Models\Refund::where('status', 'requested')->count(), 'disputes.index' => \App\Models\Dispute::where('status', 'open')->count()] : [];

    $roleLabel = ['admin' => 'Administrator', 'staff' => 'Operations', 'manager' => 'Onboarding', 'officer' => 'Acquiring', 'accounts' => 'Accounts', 'merchant' => 'Merchant', 'customer' => 'Customer'][$role];
    $initials = \Illuminate\Support\Str::of($user->name)->explode(' ')->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    $system = ! in_array($role, ['merchant', 'customer'], true) ? \App\Support\SystemStatus::summary() : null;
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Dashboard') · BanglaQR</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<div class="shell">
    <aside class="side">
        <div class="brand"><div class="mark"><i></i></div><b>BanglaQR</b></div>
        @if (in_array($role, ['customer', 'merchant'])) <small class="portal">{{ $role === 'customer' ? 'Customer Portal' : 'Merchant Portal' }}</small> @endif
        <nav class="nav" aria-label="Main">
            @foreach ($sections as [$title, $items])
                @if ($title) <div class="nav-sec">{{ $title }}</div> @endif
                @foreach ($items as [$pattern, $label, $route])
                    <a href="{{ route($role.'.'.$route) }}" class="{{ request()->routeIs($role.'.'.$pattern) ? 'on' : '' }}" @if (request()->routeIs($role.'.'.$pattern)) aria-current="page" @endif>
                        {{ $label }}
                        @if (in_array($route, ['merchants.index', 'applications.index']) && $pending) <span class="n">{{ $pending }}</span> @endif
                        @if (! empty($todo[$route])) <span class="n" title="Waiting for action">{{ $todo[$route] }}</span> @endif
                        @if ($route === 'onboarding.index' && $returned) <span class="n" title="Sent back to you">{{ $returned }}</span> @endif
                    </a>
                @endforeach
            @endforeach
        </nav>
    </aside>

    <div class="col">
        <header class="topbar">
            @if ($rt('search'))
                <form class="search" method="get" action="{{ route($role.'.search') }}" role="search">
                    <input type="search" name="q" value="{{ request()->routeIs($role.'.search') ? request('q') : '' }}" placeholder="{{ $role === 'customer' ? 'Search payments or merchants…' : 'Search merchants, QR ID, transaction…' }}" aria-label="Search">
                </form>
            @endif
            <span class="sp"></span>
            <span class="today">{{ now()->format('j M Y') }}</span>
            @if ($system)
                <span class="pill {{ $system['ok'] ? 'ok' : 'warn' }}" @if ($system['issues']) title="{{ implode(' ', $system['issues']) }}" @endif>{{ $system['label'] }}</span>
            @endif
            <details class="me">
                <summary aria-label="Account menu">
                    <span class="avatar">{{ $initials }}</span>
                    <span><b>{{ $user->name }}</b><small>{{ $role === 'customer' ? ($user->maskedPhone() ?? $roleLabel) : $roleLabel }}</small></span>
                </summary>
                <div class="me-menu">
                    <p>{{ $user->email }}</p>
                    <form method="post" action="{{ route('logout') }}">@csrf <button class="btn ghost">Sign out</button></form>
                </div>
            </details>
        </header>

        <main class="main">
            @if (session('status')) <div class="flash" role="status">{{ session('status') }}</div> @endif
            @if ($errors->any())
                <div class="flash bad" role="alert"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
            @endif
            @yield('content')
        </main>
    </div>
</div>
@stack('scripts')
</body>
</html>
