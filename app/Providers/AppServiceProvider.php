<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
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

        // $role (admin | staff | customer) doubles as the route-name prefix in every panel view.
        View::composer(['layouts.app', 'backoffice.*', 'admin.*', 'manager.*', 'officer.*', 'accounts.*', 'customer.*'], function ($view) {
            $view->with('role', auth()->user()?->role);
        });
    }
}
