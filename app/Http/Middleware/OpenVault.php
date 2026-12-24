<?php

namespace App\Http\Middleware;

use App\Security\Vault;
use Closure;
use Illuminate\Http\Request;

/** Открывает хранилище по сессии для каждого запроса группы web. */
class OpenVault
{
    public function __construct(private readonly Vault $vault) {}

    public function handle(Request $request, Closure $next)
    {
        $this->vault->resume($request);

        return $next($request);
    }
}
