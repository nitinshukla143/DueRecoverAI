<?php

namespace App\Http\Middleware;

use App\Services\Agency;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PortalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = $request->getHost();
        if (isset(Agency::domains()[$host])) {
            abort_unless($request->isSecure() && $request->isMethod('GET') && preg_match('#^/client/[a-f0-9]{64}$#D', $request->getPathInfo()), 404);
        }

        return $next($request);
    }
}
