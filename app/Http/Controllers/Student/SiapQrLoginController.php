<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\SiapSimulationAccount;
use App\Services\SiapSimulationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SiapQrLoginController extends Controller
{
    public function __invoke(Request $request, string $token): RedirectResponse
    {
        $account = SiapSimulationAccount::with('user')
            ->where('login_token', $token)
            ->first();

        if (! $account || ! $account->user) {
            $fallbackRoute = $request->routeIs('siap.qr-login') ? 'siap.index' : 'landing';

            return redirect()
                ->route($fallbackRoute)
                ->with('error', 'QR akun simulasi tidak valid atau sudah dihapus.');
        }

        $request->session()->forget([SiapSimulationService::SESSION_KEY, 'url.intended']);

        Auth::login($account->user);
        $request->session()->regenerate();

        $account->increment('scan_count');
        $account->update(['last_scanned_at' => now()]);

        if ($account->redirect_target === SiapSimulationAccount::TARGET_DASHBOARD) {
            return redirect()
                ->route('dashboard')
                ->with('success', "Berhasil masuk sebagai akun simulasi {$account->user->name}. Seluruh pembayaran di 1Langkah & SIAP aktif tanpa biaya (bypass).");
        }

        return redirect()
            ->route('siap.index')
            ->with('success', "Berhasil masuk sebagai akun simulasi {$account->user->name}. Seluruh fitur SIAP & 1Langkah aktif tanpa pembayaran.");
    }
}
