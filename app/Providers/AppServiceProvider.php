<?php

namespace App\Providers;

use App\Models\User;
use App\Services\InventoryService;
use App\Services\PromotionService;
use App\Services\SettingService;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SettingService::class);
        $this->app->singleton(InventoryService::class);
        $this->app->scoped(PromotionService::class);
    }

    public function boot(): void
    {
        if (config('smartmart.force_https')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        Paginator::useBootstrapFive();
        \Illuminate\Support\Carbon::setLocale('id');

        // RBAC dinamis: setiap "ability" adalah key permission di database.
        Gate::before(function (User $user, string $ability) {
            return $user->hasPermission($ability) ? true : null;
        });

        Blade::if('perm', fn (string ...$keys) => auth()->check() && auth()->user()->hasPermission(...$keys));

        View::composer('*', function ($view) {
            $view->with('appName', setting('app_name', 'SMARTMART AI POS'));
        });
    }
}
