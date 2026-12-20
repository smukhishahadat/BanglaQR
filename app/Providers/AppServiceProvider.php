<?php

namespace App\Providers;

use App\Models\ApiClient;
use App\Models\Dispute;
use App\Models\Merchant;
use App\Models\QrCode;
use App\Models\Refund;
use App\Models\Settlement;
use App\Models\User;
use App\Observers\AuditObserver;
use App\Support\Audit;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Self-contained pagination markup styled by public/css/app.css (no Tailwind/Vite needed).
        Paginator::defaultView('pagination.simple');
        Paginator::defaultSimpleView('pagination.simple');

        // $role (admin | staff | manager | risk | accounts | merchant | customer | officer) doubles as the route-name prefix in every panel view.
        View::composer(['layouts.app', 'backoffice.*', 'admin.*', 'manager.*', 'risk.*', 'accounts.*', 'merchant.*', 'customer.*', 'officer.*'], function ($view) {
            $view->with('role', auth()->user()?->role);
        });

        // Audit trail.
        foreach ([Merchant::class, Settlement::class, Refund::class, Dispute::class, ApiClient::class, User::class, QrCode::class] as $model) {
            $model::observe(AuditObserver::class);
        }
        Event::listen(Login::class, fn (Login $e) => Audit::log('auth.login', "{$e->user->email} signed in", $e->user));
        Event::listen(Failed::class, fn (Failed $e) => Audit::log('auth.failed', 'Failed sign-in for '.($e->credentials['email'] ?? 'unknown')));
    }
}
