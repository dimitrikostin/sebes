<?php

namespace App\Http\Middleware;

use App\Security\Vault;
use Closure;
use Illuminate\Http\Request;

class RequireAdmin
{
    public function __construct(private readonly Vault $vault) {}

    public function handle(Request $request, Closure $next)
    {
        $this->vault->requireAdmin();

        return $next($request);
    }
}
