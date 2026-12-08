<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectAlternateMainHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $mainDomain = trim((string) config('app.domain', ''));
        $siapDomain = trim((string) config('app.siap_domain', ''));

        if ($mainDomain === '' || $siapDomain === '' || strcasecmp($mainDomain, $siapDomain) === 0) {
            return $next($request);
        }

        $host = strtolower($request->getHost());
        $target = strtolower($mainDomain);

        $alternateHost = str_starts_with($target, 'www.')
            ? substr($target, 4)
            : 'www.'.$target;

        if ($host === $alternateHost && strcasecmp($alternateHost, $siapDomain) !== 0) {
            return redirect()->away(
                $request->getScheme().'://'.$mainDomain.$request->getRequestUri(),
                301
            );
        }

        return $next($request);
    }
}
