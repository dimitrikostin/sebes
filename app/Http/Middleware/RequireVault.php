<?php

namespace App\Http\Middleware;

use App\Security\Vault;
use Closure;
use Illuminate\Http\Request;

class RequireVault
{
    public function __construct(private readonly Vault $vault) {}

    public function handle(Request $request, Closure $next)
    {
        return $this->vault->isOpen() ? $next($request) : redirect()->route('login');
    }
}
