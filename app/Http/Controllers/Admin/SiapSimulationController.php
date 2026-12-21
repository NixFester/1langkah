<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SiapAssessmentService;
use App\Services\SiapSimulationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class SiapSimulationController extends Controller
{
    public function __construct(private SiapSimulationService $simulationService) {}

    /**
     * Show bilingual warning popup before launching the temporary student SIAP simulation.
     */
    public function entry(): View
    {
        $sandboxConfigured = ! empty(config('payment.xendit.sandbox_api_key'));
        $sandboxWebhookConfigured = ! empty(config('payment.xendit.sandbox_callback_token'));

        return view('siap-v2.admin.simulate', compact(
            'sandboxConfigured',
            'sandboxWebhookConfigured'
        ));
    }

    /**
     * Start temporary student simulation, force Data Diri completion first, then redirect to /siap.
     */
    public function start(Request $request): RedirectResponse
    {
        $admin = Auth::user();
        $this->simulationService->startSimulation($request, $admin);

        return redirect()->route('complete-profile')
            ->with('info', __('app.siap_sim_complete_profile_notice'));
    }

    /**
     * Show warning modal before launching temporary Super Finger scanner simulation.
     */
    public function superFingerEntry(): View
    {
        return view('siap-v2.admin.simulate-super-finger');
    }

    /**
     * Start temporary Super Finger simulation and open the scanner immediately.
     */
    public function startSuperFinger(Request $request, SiapAssessmentService $siapService): RedirectResponse
    {
        $admin = Auth::user();
        $order = $this->simulationService->startSuperFingerSimulation($request, $admin, $siapService);

        return redirect()->route('siap.super-finger.scan', $order)
            ->with('info', __('app.siap_sf_sim_started_flash'));
    }

    /**
     * Exit simulation explicitly, purge all temporary data, and restore admin session.
     */
    public function exit(Request $request): RedirectResponse
    {
        $returnUrl = $this->simulationService->endSimulation($request);

        return redirect()->to($returnUrl ?: route('admin.siap.index'))
            ->with('info', __('app.siap_sim_ended_flash'));
    }
}
