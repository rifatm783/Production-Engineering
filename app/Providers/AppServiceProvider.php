<?php

namespace App\Providers;

use App\Models\SparePart;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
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
        Paginator::useBootstrapFive();
        Carbon::setLocale(config('app.locale', 'id'));
        \App\Models\Setting::flush();

        // Jumlah notifikasi reorder untuk badge di sidebar.
        View::composer('layouts.app', function ($view) {
            $view->with('reorderCount', Auth::check()
                ? SparePart::query()->withStockStatus()->active()
                    ->whereStockStatus(SparePart::ALERT_STATUSES)->count()
                : 0);
        });
    }
}
