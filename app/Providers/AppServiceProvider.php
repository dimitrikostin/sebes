<?php

namespace App\Providers;

use App\Http\Middleware\RequireAdmin;
use App\Http\Middleware\RequireVault;
use App\Security\Vault;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Vault::class);
    }

    public function boot(): void
    {
        // Действия Livewire проходят те же проверки доступа, что и сама страница.
        Livewire::addPersistentMiddleware([RequireVault::class, RequireAdmin::class]);

        TrustProxies::at(config('sebes.trusted_proxies'));
        TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
    }
}
