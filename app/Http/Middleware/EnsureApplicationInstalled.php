<?php

namespace App\Http\Middleware;

use App\Support\Installation\InstallationState;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureApplicationInstalled
{
    public function __construct(private readonly InstallationState $installationState)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('installer.*') || $this->installationState->isInstalled()) {
            return $next($request);
        }

        return redirect()->route('installer.index');
    }
}
