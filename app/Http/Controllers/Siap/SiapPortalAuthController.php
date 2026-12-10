<?php

namespace App\Http\Controllers\Siap;

use App\Http\Controllers\Controller;
use App\Services\Siap\SiapParticipantAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class SiapPortalAuthController extends Controller
{
    public function __construct(private SiapParticipantAuthService $participantAuth) {}

    public function redirectToLogin(Request $request): RedirectResponse
    {
        return redirect()->route('siap.portal.login', $request->query());
    }

    public function showLogin(Request $request): View|RedirectResponse
    {
        if (Auth::check()) {
            $user = Auth::user();
            if ($user?->canAccessAdmin()) {
                return redirect()->route('admin.siap.pusat.dashboard');
            }
            if ($user?->isSiapPartner()) {
                return redirect()->route('siap.partner.dashboard');
            }
        }

        if ($this->participantAuth->currentParticipant()) {
            return redirect()->route('siap.participant.portal');
        }

        $activeTab = in_array($request->query('tab'), ['mitra', 'peserta', 'admin'], true)
            ? (string) $request->query('tab')
            : 'mitra';

        return view('siap-v2.auth.login', compact('activeTab'));
    }

    public function loginAccount(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'login_role' => ['nullable', 'in:mitra,admin'],
        ]);

        $remember = $request->boolean('remember');

        if (! Auth::attempt([
            'email' => strtolower(trim((string) $credentials['email'])),
            'password' => $credentials['password'],
        ], $remember)) {
            return back()
                ->withInput($request->only('email', 'login_role'))
                ->withErrors(['email' => 'Email atau kata sandi tidak sesuai.']);
        }

        $request->session()->regenerate();
        $this->participantAuth->logout();

        $user = Auth::user();
        if ($user?->canAccessAdmin()) {
            return redirect()->route('admin.siap.pusat.dashboard');
        }

        if ($user?->isSiapPartner()) {
            return redirect()->route('siap.partner.dashboard');
        }

        return redirect()->route('siap.index');
    }

    public function loginParticipant(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'activation_code' => ['required', 'string', 'max:64'],
        ]);

        $this->participantAuth->loginByCode($validated['activation_code'], $request->ip());

        if (Auth::check()) {
            Auth::logout();
        }

        return redirect()->route('siap.participant.portal');
    }

    public function logout(Request $request): RedirectResponse
    {
        $this->participantAuth->logout();

        if (Auth::check()) {
            Auth::logout();
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('siap.portal.login');
    }
}
