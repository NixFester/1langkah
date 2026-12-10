<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSiapPartner
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->route('siap.portal.login');
        }

        $partner = $user->siapPartner;
        if (! $partner) {
            if ($user->canAccessAdmin()) {
                return redirect()->route('admin.siap.pusat.dashboard');
            }

            return redirect()->route('siap.portal.login')
                ->withErrors(['email' => 'Akun ini belum terdaftar sebagai Mitra atau Distributor SIAP.']);
        }

        if ($partner->verification_status === 'suspended') {
            return redirect()->route('siap.portal.login')
                ->withErrors(['email' => 'Akun mitra Anda sedang dinonaktifkan oleh Pusat.']);
        }

        $request->attributes->set('siapPartner', $partner);

        return $next($request);
    }
}
