<?php

namespace App\Http\Controllers\Siap;

use App\Exceptions\InsufficientEntitlementException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Siap\PurchaseSiapPackageRequest;
use App\Http\Requests\Siap\PurchaseSiapTokensRequest;
use App\Http\Requests\Siap\StoreSiapChildPartnerRequest;
use App\Http\Requests\Siap\StoreSiapParticipantRequest;
use App\Http\Requests\Siap\StoreSiapSessionRequest;
use App\Http\Requests\Siap\TransferSiapTokensRequest;
use App\Models\PaymentTransaction;
use App\Models\SiapAssessment;
use App\Models\SiapAttempt;
use App\Models\SiapPackage;
use App\Models\SiapParticipant;
use App\Models\SiapPartner;
use App\Models\SiapSession;
use App\Models\SiapSessionParticipant;
use App\Models\SiapTokenTransaction;
use App\Services\Payment\PaymentService;
use App\Services\Siap\SiapEntitlementService;
use App\Services\Siap\SiapParticipantAuthService;
use App\Services\Siap\SiapPartnerTreeService;
use App\Services\Siap\SiapWalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SiapPartnerController extends Controller
{
    public function __construct(
        private SiapPartnerTreeService $treeService,
        private SiapWalletService $walletService,
        private SiapEntitlementService $entitlementService,
        private SiapParticipantAuthService $participantAuth,
        private PaymentService $paymentService
    ) {}

    public function dashboard(Request $request): View
    {
        $partner = $this->resolvePartner($request);
        $wallet = $partner->wallet;
        $activeSubscription = $this->entitlementService->resolveActiveSubscription($partner);
        $stats = $this->treeService->getOverviewStats($partner);

        $recentSessions = SiapSessionParticipant::with(['participant', 'session.assessment'])
            ->whereHas('session', fn ($q) => $q->where('siap_partner_id', $partner->id))
            ->latest('id')
            ->limit(5)
            ->get();

        $recentTransactions = SiapTokenTransaction::where('siap_partner_id', $partner->id)
            ->latest('id')
            ->limit(5)
            ->get();

        $totalReports = SiapAttempt::where('siap_partner_id', $partner->id)
            ->where('status', SiapAttempt::STATUS_COMPLETED)
            ->count();

        $activeSessionCount = SiapSession::where('siap_partner_id', $partner->id)
            ->where('status', SiapSession::STATUS_ACTIVE)
            ->count();

        return view('siap-v2.partner.dashboard', compact(
            'partner',
            'wallet',
            'activeSubscription',
            'stats',
            'recentSessions',
            'recentTransactions',
            'totalReports',
            'activeSessionCount'
        ));
    }

    public function network(Request $request): View
    {
        $partner = $this->resolvePartner($request);
        abort_if(! $partner->isDistributor(), 403, 'Menu jaringan hanya tersedia untuk akun Distributor.');

        $descendants = $this->treeService->descendantQuery($partner, false)
            ->with(['wallet', 'parent', 'subscriptions.package'])
            ->withCount(['participants', 'children'])
            ->orderBy('depth')
            ->orderBy('organization_name')
            ->get();

        $selectedTeacher = null;
        if ($request->filled('teacher')) {
            $candidate = SiapPartner::with(['wallet', 'participants', 'subscriptions.package'])
                ->findOrFail((int) $request->query('teacher'));
            abort_if(! $this->treeService->isWithinSubtree($partner, $candidate, true), 403);
            $selectedTeacher = $candidate;
        }

        $stats = $this->treeService->getOverviewStats($partner);
        $wallet = $partner->wallet;

        return view('siap-v2.partner.network', compact('partner', 'wallet', 'descendants', 'selectedTeacher', 'stats'));
    }

    public function storeChildPartner(StoreSiapChildPartnerRequest $request): RedirectResponse
    {
        $partner = $this->resolvePartner($request);
        abort_if(! $partner->isDistributor(), 403);

        $validated = $request->validated();
        $targetParent = $partner;
        if (! empty($validated['parent_id'])) {
            $candidateParent = SiapPartner::findOrFail((int) $validated['parent_id']);
            abort_if(! $this->treeService->isWithinSubtree($partner, $candidateParent, true), 403);
            $targetParent = $candidateParent;
        }

        $child = $this->treeService->createPartner(
            collect($validated)->except(['initial_tokens'])->all(),
            $targetParent,
            $request->user()
        );

        return redirect()->route('siap.partner.network')
            ->with('siap_toast', "{$child->organization_name} berhasil ditambahkan ke jaringan Anda.");
    }

    public function transferTokens(TransferSiapTokensRequest $request): RedirectResponse
    {
        $partner = $this->resolvePartner($request);
        $validated = $request->validated();
        $target = SiapPartner::findOrFail((int) $validated['target_partner_id']);

        abort_if(
            ! $partner->isDistributor() || ! $this->treeService->isWithinSubtree($partner, $target, false),
            403
        );

        try {
            $this->walletService->transferTokens(
                $partner,
                $target,
                (int) $validated['amount'],
                $request->user(),
                $validated['notes'] ?? null
            );
        } catch (InsufficientEntitlementException $e) {
            return back()->withErrors(['amount' => $e->getMessage()]);
        }

        return back()->with('siap_toast', "{$validated['amount']} token berhasil ditransfer ke {$target->organization_name}.");
    }

    public function participants(Request $request): View
    {
        $partner = $this->resolvePartner($request);
        $query = trim((string) $request->query('q', ''));

        $participants = SiapParticipant::withCount('sessionParticipants')
            ->where('siap_partner_id', $partner->id)
            ->when($query !== '', function ($q) use ($query): void {
                $q->where(function ($sub) use ($query): void {
                    $sub->where('full_name', 'like', "%{$query}%")
                        ->orWhere('email', 'like', "%{$query}%")
                        ->orWhere('code', 'like', "%{$query}%")
                        ->orWhere('activation_code', 'like', "%{$query}%");
                });
            })
            ->latest('id')
            ->get();

        $assessments = SiapAssessment::where('is_active', true)->orderBy('sort_order')->get();
        $wallet = $partner->wallet;
        $activeSubscription = $this->entitlementService->resolveActiveSubscription($partner);

        return view('siap-v2.partner.participants', compact(
            'partner',
            'participants',
            'assessments',
            'wallet',
            'activeSubscription',
            'query'
        ));
    }

    public function storeParticipant(StoreSiapParticipantRequest $request): RedirectResponse
    {
        $partner = $this->resolvePartner($request);
        $validated = $request->validated();
        $assessment = SiapAssessment::where('is_active', true)->findOrFail((int) $validated['siap_assessment_id']);

        try {
            $result = DB::transaction(function () use ($partner, $validated, $assessment, $request): array {
                $nextSeq = SiapParticipant::where('siap_partner_id', $partner->id)->count() + 1;
                $code = 'P-'.str_pad((string) $nextSeq, 3, '0', STR_PAD_LEFT);
                while (SiapParticipant::where('siap_partner_id', $partner->id)->where('code', $code)->exists()) {
                    $nextSeq++;
                    $code = 'P-'.str_pad((string) $nextSeq, 3, '0', STR_PAD_LEFT);
                }

                $participant = SiapParticipant::create([
                    'siap_partner_id' => $partner->id,
                    'code' => $code,
                    'full_name' => $validated['full_name'],
                    'email' => strtolower(trim((string) $validated['email'])),
                    'phone' => $validated['phone'],
                    'birth_date' => $validated['birth_date'],
                    'gender' => $validated['gender'],
                    'blood_type' => $validated['blood_type'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                    'activation_code' => $this->participantAuth->generateActivationCode(),
                    'activation_code_sent_at' => now(),
                    'activation_code_expires_at' => now()->addDays(90),
                    'status' => SiapParticipant::STATUS_INVITED,
                ]);

                $entitlement = $this->entitlementService->authorizeAndConsume(
                    $partner,
                    $assessment,
                    SiapParticipant::class,
                    $participant->id,
                    $request->user(),
                    "Aktivasi peserta {$participant->full_name} ({$assessment->title})"
                );

                $session = SiapSession::create([
                    'siap_partner_id' => $partner->id,
                    'siap_assessment_id' => $assessment->id,
                    'session_code' => 'SIAP-'.strtoupper(Str::random(6)),
                    'title' => "{$assessment->title} — {$participant->full_name}",
                    'purpose' => 'Asesmen Mandiri Peserta',
                    'time_limit_minutes' => max(5, (int) $assessment->time_limit_minutes),
                    'max_attempts' => 1,
                    'status' => SiapSession::STATUS_ACTIVE,
                ]);

                SiapSessionParticipant::create([
                    'siap_session_id' => $session->id,
                    'siap_participant_id' => $participant->id,
                    'entitlement_source' => $entitlement['source'],
                    'token_transaction_id' => $entitlement['token_transaction']?->id,
                    'status' => SiapSessionParticipant::STATUS_NOT_STARTED,
                ]);

                return [
                    'participant' => $participant,
                    'entitlement' => $entitlement,
                ];
            });
        } catch (InsufficientEntitlementException $e) {
            return back()->withInput()->withErrors(['siap_assessment_id' => $e->getMessage()]);
        }

        $partner->wallet?->refresh();

        return redirect()->route('siap.partner.participants')->with('siap_participant_created', [
            'name' => $result['participant']->full_name,
            'email' => $result['participant']->email,
            'code' => $result['participant']->activation_code,
            'source' => $result['entitlement']['source'],
            'tokens_deducted' => $result['entitlement']['source'] === 'token' ? max(1, (int) $assessment->token_cost) : 0,
            'remaining_tokens' => (int) ($partner->wallet?->available_tokens ?? 0),
        ]);
    }

    public function resendActivationCode(Request $request, SiapParticipant $participant): RedirectResponse
    {
        $partner = $this->resolvePartner($request);
        abort_if((int) $participant->siap_partner_id !== (int) $partner->id, 403);

        $participant->update(['activation_code_sent_at' => now()]);

        return back()->with('siap_toast', "Kode aktivasi {$participant->activation_code} berhasil dikirim ulang ke {$participant->email}.");
    }

    public function catalog(Request $request): View
    {
        $partner = $this->resolvePartner($request);
        $query = trim((string) $request->query('q', ''));
        $category = (string) $request->query('category', 'Semua Kategori');

        $assessments = SiapAssessment::where('is_active', true)
            ->when($category !== '' && $category !== 'Semua Kategori', fn ($q) => $q->where('category_name', $category))
            ->when($query !== '', function ($q) use ($query): void {
                $q->where(function ($sub) use ($query): void {
                    $sub->where('title', 'like', "%{$query}%")
                        ->orWhere('subtitle', 'like', "%{$query}%")
                        ->orWhere('description', 'like', "%{$query}%");
                });
            })
            ->orderBy('sort_order')
            ->get();

        $categories = SiapAssessment::where('is_active', true)
            ->distinct()
            ->pluck('category_name')
            ->filter()
            ->values();

        return view('siap-v2.partner.catalog', compact('partner', 'assessments', 'categories', 'query', 'category'));
    }

    public function catalogDetail(Request $request, SiapAssessment $assessment): View
    {
        $partner = $this->resolvePartner($request);
        $assessment->loadMissing('categories');

        return view('siap-v2.partner.catalog-detail', compact('partner', 'assessment'));
    }

    public function sessions(Request $request): View
    {
        $partner = $this->resolvePartner($request);
        $query = trim((string) $request->query('q', ''));

        $sessions = SiapSession::with('assessment')
            ->withCount([
                'sessionParticipants',
                'sessionParticipants as completed_count' => fn ($q) => $q->where('status', SiapSessionParticipant::STATUS_COMPLETED),
            ])
            ->where('siap_partner_id', $partner->id)
            ->when($query !== '', fn ($q) => $q->where('title', 'like', "%{$query}%"))
            ->latest('id')
            ->get();

        return view('siap-v2.partner.sessions', compact('partner', 'sessions', 'query'));
    }

    public function createSession(Request $request): View
    {
        $partner = $this->resolvePartner($request);
        $assessments = SiapAssessment::where('is_active', true)->orderBy('sort_order')->get();
        $selectedAssessmentId = (int) $request->query('assessment', $assessments->first()?->id ?? 0);
        $participants = SiapParticipant::where('siap_partner_id', $partner->id)->latest('id')->get();
        $wallet = $partner->wallet;
        $activeSubscription = $this->entitlementService->resolveActiveSubscription($partner);

        return view('siap-v2.partner.session-create', compact(
            'partner',
            'assessments',
            'selectedAssessmentId',
            'participants',
            'wallet',
            'activeSubscription'
        ));
    }

    public function storeSession(StoreSiapSessionRequest $request): RedirectResponse
    {
        $partner = $this->resolvePartner($request);
        $validated = $request->validated();
        $assessment = SiapAssessment::where('is_active', true)->findOrFail((int) $validated['siap_assessment_id']);

        $participants = SiapParticipant::where('siap_partner_id', $partner->id)
            ->whereIn('id', $validated['participant_ids'])
            ->get();

        abort_if($participants->isEmpty(), 422, 'Pilih minimal satu peserta terdaftar.');

        try {
            $session = DB::transaction(function () use ($partner, $validated, $assessment, $participants, $request): SiapSession {
                $session = SiapSession::create([
                    'siap_partner_id' => $partner->id,
                    'siap_assessment_id' => $assessment->id,
                    'session_code' => 'SIAP-'.strtoupper(Str::random(6)),
                    'title' => $validated['title'],
                    'purpose' => $validated['purpose'] ?? null,
                    'description' => $validated['description'] ?? null,
                    'starts_at' => $validated['starts_at'] ?? now(),
                    'ends_at' => $validated['ends_at'] ?? null,
                    'time_limit_minutes' => (int) $validated['time_limit_minutes'],
                    'max_attempts' => (int) $validated['max_attempts'],
                    'status' => $request->boolean('activate_now', true)
                        ? SiapSession::STATUS_ACTIVE
                        : SiapSession::STATUS_SCHEDULED,
                ]);

                foreach ($participants as $participant) {
                    $entitlement = $this->entitlementService->authorizeAndConsume(
                        $partner,
                        $assessment,
                        SiapSession::class,
                        $session->id,
                        $request->user(),
                        "Sesi {$session->title} — {$participant->full_name}"
                    );

                    SiapSessionParticipant::create([
                        'siap_session_id' => $session->id,
                        'siap_participant_id' => $participant->id,
                        'entitlement_source' => $entitlement['source'],
                        'token_transaction_id' => $entitlement['token_transaction']?->id,
                        'status' => SiapSessionParticipant::STATUS_NOT_STARTED,
                    ]);
                }

                return $session;
            });
        } catch (InsufficientEntitlementException $e) {
            return back()->withInput()->withErrors(['participant_ids' => $e->getMessage()]);
        }

        return redirect()->route('siap.partner.sessions.show', $session)
            ->with('siap_toast', "Sesi {$session->title} berhasil dibuat ({$participants->count()} peserta).");
    }

    public function sessionDetail(Request $request, SiapSession $session): View
    {
        $partner = $this->resolvePartner($request);
        abort_if((int) $session->siap_partner_id !== (int) $partner->id, 403);

        $session->loadMissing(['assessment', 'sessionParticipants.participant', 'sessionParticipants.attempt']);

        return view('siap-v2.partner.session-detail', compact('partner', 'session'));
    }

    public function reports(Request $request): View
    {
        $partner = $this->resolvePartner($request);
        $attempts = SiapAttempt::with(['assessment', 'participant'])
            ->where('siap_partner_id', $partner->id)
            ->where('status', SiapAttempt::STATUS_COMPLETED)
            ->latest('completed_at')
            ->get();

        return view('siap-v2.partner.reports', compact('partner', 'attempts'));
    }

    public function reportDetail(Request $request, SiapAttempt $attempt): View
    {
        $partner = $this->resolvePartner($request);
        $attemptPartner = $attempt->partner;

        $allowed = (int) $attempt->siap_partner_id === (int) $partner->id
            || ($partner->isDistributor()
                && $partner->can_view_child_results
                && $attemptPartner !== null
                && $this->treeService->isWithinSubtree($partner, $attemptPartner, true));

        abort_if(! $allowed, 403);

        $attempt->loadMissing(['assessment', 'participant', 'partner']);

        return view('siap-v2.partner.report-detail', compact('partner', 'attempt'));
    }

    public function toggleShareReport(Request $request, SiapAttempt $attempt): RedirectResponse
    {
        $partner = $this->resolvePartner($request);
        abort_if((int) $attempt->siap_partner_id !== (int) $partner->id, 403);

        $share = ! $attempt->is_shared_with_participant;
        $attempt->update([
            'is_shared_with_participant' => $share,
            'shared_at' => $share ? now() : null,
        ]);

        SiapSessionParticipant::where('siap_attempt_id', $attempt->id)->update([
            'is_result_shared' => $share,
            'shared_at' => $share ? now() : null,
        ]);

        return back()->with('siap_toast', $share ? 'Laporan berhasil dibagikan ke portal peserta.' : 'Akses laporan peserta dinonaktifkan.');
    }

    public function wallet(Request $request): View
    {
        $partner = $this->resolvePartner($request);
        $wallet = $partner->wallet;
        $activeSubscription = $this->entitlementService->resolveActiveSubscription($partner);
        $transactions = SiapTokenTransaction::with('counterparty')
            ->where('siap_partner_id', $partner->id)
            ->latest('id')
            ->limit(50)
            ->get();

        $tokenPackage = SiapPackage::where('billing_type', SiapPackage::BILLING_TOKEN_PACK)
            ->where('is_active', true)
            ->first();

        $annualPackages = SiapPackage::where('billing_type', SiapPackage::BILLING_UNLIMITED_ANNUAL)
            ->where('is_active', true)
            ->where(function ($q) use ($partner): void {
                $q->where('target_partner_type', 'any')
                    ->orWhere('target_partner_type', $partner->type);
            })
            ->orderBy('price_idr')
            ->get();

        $unitPrice = (int) ($tokenPackage?->price_idr ?? 10000);
        $minQuantity = (int) ($tokenPackage?->min_quantity ?? 50);

        return view('siap-v2.partner.wallet', compact(
            'partner',
            'wallet',
            'activeSubscription',
            'transactions',
            'unitPrice',
            'minQuantity',
            'annualPackages'
        ));
    }

    public function purchaseTokens(PurchaseSiapTokensRequest $request): RedirectResponse
    {
        $partner = $this->resolvePartner($request);
        $validated = $request->validated();

        $tokenPackage = SiapPackage::where('billing_type', SiapPackage::BILLING_TOKEN_PACK)
            ->where('is_active', true)
            ->first();

        $unitPrice = (int) ($tokenPackage?->price_idr ?? 10000);
        $minQty = (int) ($tokenPackage?->min_quantity ?? 50);
        $qty = max($minQty, (int) $validated['token_quantity']);
        $totalAmount = $qty * $unitPrice;

        $payment = $this->paymentService->createPayment(
            $request->user(),
            'siap_partner_token',
            $partner->id,
            $totalAmount,
            "Pembelian {$qty} Token SIAP 1Langkah",
            [
                'siap_partner_id' => $partner->id,
                'token_quantity' => $qty,
                'unit_price_idr' => $unitPrice,
                'payment_channel' => $validated['payment_channel'] ?? 'xendit',
            ]
        );

        if (! empty($payment['checkout_url'])) {
            return redirect()->away((string) $payment['checkout_url']);
        }

        $tx = ! empty($payment['external_id'])
            ? PaymentTransaction::where('external_id', $payment['external_id'])->first()
            : null;

        $this->walletService->creditTokens(
            $partner,
            $qty,
            SiapTokenTransaction::TYPE_PURCHASE,
            [
                'unit_price_idr' => $unitPrice,
                'total_price_idr' => $totalAmount,
                'payment_transaction_id' => $tx?->id,
                'created_by' => $request->user()?->id,
                'notes' => "Pembelian {$qty} token",
            ]
        );

        return redirect()->route('siap.partner.wallet')
            ->with('siap_toast', "{$qty} token berhasil ditambahkan ke Dompet Token Anda.");
    }

    public function purchasePackage(PurchaseSiapPackageRequest $request): RedirectResponse
    {
        $partner = $this->resolvePartner($request);
        $package = SiapPackage::where('billing_type', SiapPackage::BILLING_UNLIMITED_ANNUAL)
            ->where('is_active', true)
            ->findOrFail((int) $request->validated('siap_package_id'));

        abort_if(
            $package->target_partner_type !== 'any' && $package->target_partner_type !== $partner->type,
            403,
            'Paket ini tidak tersedia untuk tipe akun Anda.'
        );

        $payment = $this->paymentService->createPayment(
            $request->user(),
            'siap_partner_package',
            $package->id,
            (int) $package->price_idr,
            $package->name,
            [
                'siap_partner_id' => $partner->id,
                'siap_package_id' => $package->id,
            ]
        );

        if (! empty($payment['checkout_url'])) {
            return redirect()->away((string) $payment['checkout_url']);
        }

        $tx = ! empty($payment['external_id'])
            ? PaymentTransaction::where('external_id', $payment['external_id'])->first()
            : null;

        $this->entitlementService->activateSubscription(
            $partner,
            $package,
            $tx,
            $request->user(),
            "Aktivasi paket {$package->name}"
        );

        return redirect()->route('siap.partner.wallet')
            ->with('siap_toast', "Paket {$package->name} aktif untuk 1 tahun.");
    }

    public function settings(Request $request): View
    {
        $partner = $this->resolvePartner($request);

        return view('siap-v2.partner.settings', compact('partner'));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $partner = $this->resolvePartner($request);

        $validated = $request->validate([
            'organization_name' => ['required', 'string', 'max:255'],
            'organization_type' => ['nullable', 'string', 'max:64'],
            'pic_name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'city' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:500'],
        ]);

        $partner->update($validated);

        return back()->with('siap_toast', 'Perubahan profil organisasi berhasil disimpan.');
    }

    private function resolvePartner(Request $request): SiapPartner
    {
        /** @var SiapPartner|null $partner */
        $partner = $request->attributes->get('siapPartner') ?? $request->user()?->siapPartner;
        abort_if($partner === null, 403);

        return $partner->loadMissing(['wallet', 'user', 'parent']);
    }
}
