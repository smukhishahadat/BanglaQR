@php
    $user = auth()->user();
    $role = $user->role;
    $nav = match ($role) {
        'admin' => [['dashboard', 'Dashboard', 'dashboard'], ['onboarding.*', 'Onboard merchant', 'onboarding.index'], ['merchants.*', 'Merchants', 'merchants.index'], ['transactions.*', 'Transactions', 'transactions.index'], ['refunds.*', 'Refunds', 'refunds.index'], ['settlements.*', 'Settlements', 'settlements.index'], ['api-clients.*', 'API clients', 'api-clients.index'], ['staff.*', 'Staff', 'staff.index']],
        'staff' => [['dashboard', 'Dashboard', 'dashboard'], ['onboarding.*', 'Onboard merchant', 'onboarding.index'], ['merchants.*', 'Merchants', 'merchants.index'], ['transactions.*', 'Transactions', 'transactions.index'], ['refunds.*', 'Refunds', 'refunds.index'], ['settlements.*', 'Settlements', 'settlements.index']],
        'officer' => [['dashboard', 'Dashboard', 'dashboard'], ['exceptions.*', 'Exceptions', 'exceptions.index'], ['merchants.*', 'Merchants', 'merchants.index'], ['transactions.*', 'Transactions', 'transactions.index'], ['refunds.*', 'Refunds', 'refunds.index'], ['settlements.*', 'Settlements', 'settlements.index']],
        'accounts' => [['dashboard', 'Dashboard', 'dashboard'], ['settlements.*', 'Settlements', 'settlements.index'], ['refunds.*', 'Refunds', 'refunds.index'], ['transactions.*', 'Transactions', 'transactions.index'], ['merchants.*', 'Merchants', 'merchants.index']],
        'manager' => [['dashboard', 'Dashboard', 'dashboard'], ['applications.*', 'Applications', 'applications.index']],
        default => [['dashboard', 'Dashboard', 'dashboard'], ['qr.*', 'QR codes', 'qr.index'], ['transactions.*', 'Transactions', 'transactions.index'], ['settlements.*', 'Settlements', 'settlements.index'], ['refunds.*', 'Refunds', 'refunds.index'], ['profile.*', 'Business profile', 'profile.edit']],
    };
    $pending = in_array($role, ['admin', 'staff', 'manager']) ? \App\Models\Merchant::where('status', 'pending')->count() : 0;
    $returned = in_array($role, ['admin', 'staff']) ? \App\Models\Merchant::where('status', 'returned')->where('onboarded_by', $user->id)->count() : 0;
    $todo = in_array($role, ['admin', 'accounts']) ? ['settlements.index' => \App\Models\Settlement::where('status', 'pending')->count(), 'refunds.index' => \App\Models\Refund::where('status', 'requested')->count()] : [];
    $panelName = ['admin' => 'Administration', 'staff' => 'Operations', 'manager' => 'Onboarding', 'officer' => 'Acquiring operations', 'accounts' => 'Accounts', 'customer' => 'Merchant portal'][$role];
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Dashboard') · Bangla QR Acquiring</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<div class="shell">
    <aside class="side">
        <div class="brand">
            <div class="mark"><i></i></div>
            <div><b>বাংলা QR</b><small>{{ $panelName }}</small></div>
        </div>
        <nav class="nav" aria-label="Main">
            @foreach ($nav as [$pattern, $label, $route])
                <a href="{{ route($role.'.'.$route) }}" class="{{ request()->routeIs($role.'.'.$pattern) ? 'on' : '' }}">
                    {{ $label }}
                    @if (in_array($route, ['merchants.index', 'applications.index']) && $pending) <span class="n">{{ $pending }}</span> @endif
                    @if (! empty($todo[$route])) <span class="n" title="Waiting for action">{{ $todo[$route] }}</span> @endif
                    @if ($route === 'onboarding.index' && $returned) <span class="n" title="Sent back to you">{{ $returned }}</span> @endif
                </a>
            @endforeach
        </nav>
        <div class="who">
            <b>{{ $user->name }}</b>
            <span>{{ ucfirst($role) }}</span>
            <form method="post" action="{{ route('logout') }}">@csrf <button>Sign out</button></form>
        </div>
    </aside>

    <main class="main">
        @if (session('status')) <div class="flash" role="status">{{ session('status') }}</div> @endif
        @if ($errors->any())
            <div class="flash bad" role="alert"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
        @endif
        @yield('content')
    </main>
</div>
</body>
</html>
