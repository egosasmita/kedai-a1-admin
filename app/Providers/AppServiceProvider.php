<?php

namespace App\Providers;

use App\Services\SidebarShiftService;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as ViewInstance;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('components.admin.sidebar', function (ViewInstance $view): void {
            $view->with('shift', app(SidebarShiftService::class)->current());
        });
    }
}
