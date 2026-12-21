<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreSiapSimulationAccountRequest;
use App\Models\Certificate;
use App\Models\Enrollment;
use App\Models\EventRegistration;
use App\Models\MentorSession;
use App\Models\PaymentTransaction;
use App\Models\SiapAttempt;
use App\Models\SiapOrder;
use App\Models\SiapSimulationAccount;
use App\Models\TestAttempt;
use App\Models\User;
use App\Services\SiapAssessmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SiapSimulationAccountController extends Controller
{
    public function index(): View
    {
        $isSiapPortal = request()->routeIs('admin.siap.*');
        $defaultRedirectTarget = $isSiapPortal
            ? SiapSimulationAccount::TARGET_SIAP
            : SiapSimulationAccount::TARGET_DASHBOARD;

        $accounts = SiapSimulationAccount::with(['user', 'creator'])
            ->latest()
            ->get();

        $nextNumber = SiapSimulationAccount::count() + 1;
        $randomSuffix = strtolower(Str::random(6));

        $prefill = [
            'label' => "Akun Simulasi #{$nextNumber}",
            'name' => "Siswa Simulasi {$nextNumber}",
            'email' => "simulasi.siap.{$randomSuffix}@gmail.com",
            'phone' => '081234567890',
            'birth_place' => 'Jakarta',
            'birth_date' => '2008-05-15',
            'address' => 'Jl. Simulasi Pendidikan No. 10, Jakarta Selatan',
            'purpose' => 'Simulasi 1Langkah & SIAP (Bypass Pembayaran)',
            'redirect_target' => $defaultRedirectTarget,
        ];

        $stats = [
            'total' => $accounts->count(),
            'siap_target' => $accounts->where('redirect_target', SiapSimulationAccount::TARGET_SIAP)->count(),
            'dashboard_target' => $accounts->where('redirect_target', SiapSimulationAccount::TARGET_DASHBOARD)->count(),
            'total_scans' => (int) $accounts->sum('scan_count'),
        ];

        if ($isSiapPortal) {
            return view('siap-v2.admin.simulation-accounts', [
                'accounts' => $accounts,
                'prefill' => $prefill,
                'stats' => $stats,
                'storeRoute' => 'admin.siap.simulation-accounts.store',
                'destroyRoute' => 'admin.siap.simulation-accounts.destroy',
            ]);
        }

        return view('admin.siap.simulation-accounts', [
            'accounts' => $accounts,
            'prefill' => $prefill,
            'layout' => 'layouts.app',
            'activePage' => 'admin.simulation-accounts.index',
            'storeRoute' => 'admin.simulation-accounts.store',
            'destroyRoute' => 'admin.simulation-accounts.destroy',
            'backUrl' => route('admin.dashboard'),
            'backLabel' => 'Kembali ke Admin Dashboard',
            'isSiapPortal' => false,
        ]);
    }

    public function store(StoreSiapSimulationAccountRequest $request, SiapAssessmentService $siapService): RedirectResponse
    {
        $isSiapPortal = $request->routeIs('admin.siap.*');
        $validated = $request->validated();
        $redirectTarget = $validated['redirect_target']
            ?? ($isSiapPortal ? SiapSimulationAccount::TARGET_SIAP : SiapSimulationAccount::TARGET_DASHBOARD);

        $account = DB::transaction(function () use ($validated, $siapService, $redirectTarget): SiapSimulationAccount {
            $username = 'siap_qr_'.strtolower(Str::random(10));
            while (User::where('username', $username)->exists()) {
                $username = 'siap_qr_'.strtolower(Str::random(10));
            }

            $user = User::create([
                'name' => trim($validated['name']),
                'username' => $username,
                'email' => strtolower(trim($validated['email'])),
                'phone' => trim($validated['phone']),
                'birth_place' => trim($validated['birth_place']),
                'birth_date' => $validated['birth_date'],
                'address' => trim($validated['address']),
                'purpose' => trim((string) ($validated['purpose'] ?? '')) ?: 'Simulasi 1Langkah & SIAP (Bypass Pembayaran)',
                'role' => 'student',
                'password' => Str::random(24),
                'email_verified_at' => now(),
            ]);

            $account = SiapSimulationAccount::create([
                'user_id' => $user->id,
                'created_by' => Auth::id(),
                'label' => trim($validated['label']),
                'login_token' => Str::random(48),
                'redirect_target' => $redirectTarget,
                'bypass_payment' => true,
            ]);

            SiapOrder::create([
                'user_id' => $user->id,
                'product_type' => SiapOrder::PRODUCT_BUNDLE,
                'product_name' => 'Paket Lengkap SIAP (Akun Simulasi QR)',
                'participant_name' => $user->name,
                'email' => $user->email,
                'parent_whatsapp' => $user->phone,
                'parental_consent' => true,
                'payment_method' => 'qr_simulation_bypass',
                'normal_price' => 0,
                'discount_amount' => 0,
                'final_price' => 0,
                'status' => SiapOrder::STATUS_PAID,
                'redeem_code' => $siapService->generateRedeemCode(),
                'redeem_status' => SiapOrder::REDEEM_UNUSED,
                'paid_at' => now(),
            ]);

            return $account;
        });

        $indexRoute = $isSiapPortal
            ? 'admin.siap.simulation-accounts.index'
            : 'admin.simulation-accounts.index';

        $message = "Akun simulasi \"{$account->label}\" & QR login berhasil dibuat.";

        $redirect = redirect()
            ->route($indexRoute)
            ->with('success', $message)
            ->with('created_account_id', $account->id);

        if ($isSiapPortal) {
            $redirect->with('siap_toast', $message);
        }

        return $redirect;
    }

    public function destroy(SiapSimulationAccount $simulationAccount): RedirectResponse
    {
        $isSiapPortal = request()->routeIs('admin.siap.*');
        $label = $simulationAccount->label;
        $user = $simulationAccount->user;

        DB::transaction(function () use ($simulationAccount, $user): void {
            if ($user) {
                $attemptIds = SiapAttempt::where('user_id', $user->id)->pluck('id');

                Certificate::where('user_id', $user->id)->delete();
                if ($attemptIds->isNotEmpty()) {
                    Certificate::where('certifiable_type', SiapAttempt::class)
                        ->whereIn('certifiable_id', $attemptIds)
                        ->delete();
                }

                $txIds = SiapOrder::where('user_id', $user->id)
                    ->whereNotNull('payment_transaction_id')
                    ->pluck('payment_transaction_id');

                SiapOrder::where('user_id', $user->id)->delete();
                PaymentTransaction::where('user_id', $user->id)->delete();
                if ($txIds->isNotEmpty()) {
                    PaymentTransaction::whereIn('id', $txIds)->delete();
                }

                SiapAttempt::where('user_id', $user->id)->delete();
                TestAttempt::where('user_id', $user->id)->delete();

                Enrollment::where('user_id', $user->id)->delete();
                EventRegistration::where('user_id', $user->id)->delete();
                MentorSession::where('user_id', $user->id)->delete();

                if (Schema::hasTable('course_ratings')) {
                    DB::table('course_ratings')->where('user_id', $user->id)->delete();
                }
                if (Schema::hasTable('bootcamp_ratings')) {
                    DB::table('bootcamp_ratings')->where('user_id', $user->id)->delete();
                }

                $user->activityLogs()->delete();
                $user->xpTransactions()->delete();
                $user->achievements()->delete();
                $user->settings()->delete();

                if (Schema::hasTable('notifications')) {
                    if (Schema::hasColumn('notifications', 'user_id')) {
                        DB::table('notifications')->where('user_id', $user->id)->delete();
                    } elseif (Schema::hasColumn('notifications', 'notifiable_id')) {
                        DB::table('notifications')
                            ->where('notifiable_type', User::class)
                            ->where('notifiable_id', $user->id)
                            ->delete();
                    }
                }
            }

            $simulationAccount->delete();
            $user?->delete();
        });

        $indexRoute = $isSiapPortal
            ? 'admin.siap.simulation-accounts.index'
            : 'admin.simulation-accounts.index';

        $message = "Akun simulasi \"{$label}\" beserta seluruh data & QR login berhasil dihapus.";

        $redirect = redirect()
            ->route($indexRoute)
            ->with('success', $message);

        if ($isSiapPortal) {
            $redirect->with('siap_toast', $message);
        }

        return $redirect;
    }
}
