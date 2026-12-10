<?php

namespace App\Http\Middleware;

use App\Services\Siap\SiapParticipantAuthService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSiapParticipant
{
    public function __construct(private SiapParticipantAuthService $authService) {}

    public function handle(Request $request, Closure $next): Response
    {
        $participant = $this->authService->currentParticipant();

        if (! $participant) {
            return redirect()->route('siap.portal.login', ['tab' => 'peserta'])
                ->withErrors(['activation_code' => 'Masukkan kode aktivasi yang valid untuk mengakses portal peserta.']);
        }

        if ($participant->isExpired()) {
            $this->authService->logout();

            return redirect()->route('siap.portal.login', ['tab' => 'peserta'])
                ->withErrors(['activation_code' => 'Kode aktivasi Anda sudah kedaluwarsa. Hubungi mitra penyelenggara.']);
        }

        $request->attributes->set('siapParticipant', $participant);

        return $next($request);
    }
}
