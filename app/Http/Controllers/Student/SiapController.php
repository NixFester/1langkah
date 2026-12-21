<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\PaymentTransaction;
use App\Models\PromoCode;
use App\Models\SiapAssessment;
use App\Models\SiapAttempt;
use App\Models\SiapBulkBatchItem;
use App\Models\SiapOrder;
use App\Models\TestAttempt;
use App\Models\User;
use App\Services\AchievementService;
use App\Services\Payment\Drivers\XenditPaymentDriver;
use App\Services\Payment\PaymentService;
use App\Services\Siap\SiapParticipantAuthService;
use App\Services\SiapAssessmentService;
use App\Services\SiapSimulationService;
use App\Services\SuperFingerService;
use App\Services\XpService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SiapController extends Controller
{
    public function __construct(
        private SiapAssessmentService $siapService,
        private XpService $xpService,
        private SuperFingerService $superFingerService
    ) {}

    private function getGuestToken(): string
    {
        $token = session('siap_guest_token');
        if (! is_string($token) || $token === '') {
            $token = (string) Str::uuid();
            session(['siap_guest_token' => $token]);
        }

        return $token;
    }

    private function scopeActor(Builder $query, ?User $user, string $guestToken): Builder
    {
        if ($user) {
            return $query->where('user_id', $user->id);
        }

        return $query->where('guest_token', $guestToken);
    }

    private function actorOwns(object $model, ?User $user, string $guestToken): bool
    {
        if ($user && $user->canAccessAdmin()) {
            return true;
        }

        if ($user && isset($model->user_id) && (int) $model->user_id === (int) $user->id) {
            return true;
        }

        return ! empty($model->guest_token) && hash_equals((string) $model->guest_token, $guestToken);
    }

    /**
     * SIAP Asesmen Hub (Multiple Intelligence Test + Psycho Geometric Test + Super Finger + Bundle)
     */
    public function index(): View
    {
        $user = Auth::user();
        $guestToken = $this->getGuestToken();

        $assessments = SiapAssessment::where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $latestAttempts = $this->scopeActor(SiapAttempt::query(), $user, $guestToken)
            ->where('status', SiapAttempt::STATUS_COMPLETED)
            ->latest('completed_at')
            ->get()
            ->groupBy('siap_assessment_id')
            ->map(fn ($items) => $items->first());

        $inProgressAttempts = $this->scopeActor(SiapAttempt::query(), $user, $guestToken)
            ->where('status', SiapAttempt::STATUS_IN_PROGRESS)
            ->latest('updated_at')
            ->get()
            ->groupBy('siap_assessment_id')
            ->map(fn ($items) => $items->first());

        $pricing = $this->siapService->getPricing();

        return view('pages.siap.index', compact(
            'user',
            'assessments',
            'latestAttempts',
            'inProgressAttempts',
            'pricing'
        ));
    }

    /**
     * Assessment Intro Page + Pre-Start Confirmation Dialog
     */
    public function intro(SiapAssessment $assessment): View
    {
        $user = Auth::user();
        $guestToken = $this->getGuestToken();
        $assessment->load(['categories']);

        $inProgressAttempt = $this->scopeActor(SiapAttempt::query(), $user, $guestToken)
            ->where('siap_assessment_id', $assessment->id)
            ->where('status', SiapAttempt::STATUS_IN_PROGRESS)
            ->latest('updated_at')
            ->first();

        $latestCompleted = $this->scopeActor(SiapAttempt::query(), $user, $guestToken)
            ->where('siap_assessment_id', $assessment->id)
            ->where('status', SiapAttempt::STATUS_COMPLETED)
            ->latest('completed_at')
            ->first();

        $isUnlocked = $this->siapService->userHasUnlockedAssessment($user, $assessment, $guestToken);

        return view('pages.siap.intro', compact(
            'user',
            'assessment',
            'inProgressAttempt',
            'latestCompleted',
            'isUnlocked'
        ));
    }

    /**
     * Assessment Taking Page (Biodata + 1-by-1 Interactive Questions, no timer, no retake)
     */
    public function take(SiapAssessment $assessment): View|RedirectResponse
    {
        if (! Auth::check()) {
            session()->put('url.intended', route('siap.take', $assessment));

            return redirect()->route('signup')
                ->with('info', 'Silakan daftar dan lengkapi data diri Anda terlebih dahulu sebelum mengerjakan asesmen. Setelah selesai, Anda akan otomatis diarahkan kembali ke halaman pengerjaan asesmen.');
        }

        $user = Auth::user();
        $guestToken = $this->getGuestToken();

        $existingCompleted = $this->scopeActor(SiapAttempt::query(), $user, $guestToken)
            ->where('siap_assessment_id', $assessment->id)
            ->where('status', SiapAttempt::STATUS_COMPLETED)
            ->latest('completed_at')
            ->first();

        if ($existingCompleted) {
            return redirect()->route('siap.results', $existingCompleted)
                ->with('info', 'Anda sudah menyelesaikan '.$assessment->title.'.');
        }

        $assessment->load([
            'categories',
            'questions' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order'),
        ]);

        $draft = $this->scopeActor(SiapAttempt::query(), $user, $guestToken)
            ->where('siap_assessment_id', $assessment->id)
            ->where('status', SiapAttempt::STATUS_IN_PROGRESS)
            ->latest('updated_at')
            ->first();

        $lastPersonalInfo = $this->scopeActor(SiapAttempt::query(), $user, $guestToken)
            ->whereNotNull('participant_name')
            ->latest()
            ->first();

        if (! $lastPersonalInfo && $user) {
            $lastPersonalInfo = TestAttempt::where('user_id', $user->id)
                ->whereNotNull('participant_name')
                ->latest()
                ->first();
        }

        $isSimulation = session()->has(SiapSimulationService::SESSION_KEY)
            && $user
            && app(SiapSimulationService::class)->isSimulationUser($user);

        if (! $draft) {
            $defaultGoogleEmail = ($user && Str::endsWith(strtolower((string) $user->email), ['@gmail.com', '@googlemail.com']))
                ? $user->email
                : ($lastPersonalInfo?->google_email ?? '');

            if ($defaultGoogleEmail === '' && $isSimulation) {
                $adminId = session(SiapSimulationService::SESSION_KEY.'.admin_id');
                $adminUser = $adminId ? User::find((int) $adminId) : null;
                $defaultGoogleEmail = ($adminUser && Str::endsWith(strtolower((string) $adminUser->email), ['@gmail.com', '@googlemail.com']))
                    ? $adminUser->email
                    : 'simulasi.siswa@gmail.com';
            }

            $draft = SiapAttempt::create([
                'user_id' => $user?->id,
                'guest_token' => $user ? null : $guestToken,
                'siap_assessment_id' => $assessment->id,
                'status' => SiapAttempt::STATUS_IN_PROGRESS,
                'participant_name' => $lastPersonalInfo?->participant_name ?? $user?->name,
                'google_email' => $defaultGoogleEmail,
                'birth_place' => null,
                'birth_date' => $lastPersonalInfo?->birth_date ?? $user?->birth_date,
                'address' => $lastPersonalInfo?->address ?? $user?->address,
                'whatsapp' => $lastPersonalInfo?->whatsapp ?? $user?->phone,
                'answers' => $isSimulation ? $this->buildSimulationAnswers($assessment) : [],
                'started_at' => now(),
            ]);
        } elseif ($isSimulation && empty($draft->answers)) {
            $draft->update([
                'answers' => $this->buildSimulationAnswers($assessment),
            ]);
        }

        $isUnlocked = $this->siapService->userHasUnlockedAssessment($user, $assessment, $guestToken);

        return view('pages.siap.take', compact(
            'user',
            'assessment',
            'draft',
            'lastPersonalInfo',
            'isUnlocked'
        ));
    }

    /**
     * AJAX Autosave for in-progress SIAP assessment answers & biodata.
     */
    public function saveProgress(Request $request, SiapAssessment $assessment): JsonResponse
    {
        if (! Auth::check()) {
            session()->put('url.intended', route('siap.take', $assessment));

            return response()->json([
                'saved' => false,
                'redirect' => route('signup'),
            ], 401);
        }

        $user = Auth::user();
        $guestToken = $this->getGuestToken();

        $draft = $this->scopeActor(SiapAttempt::query(), $user, $guestToken)
            ->where('siap_assessment_id', $assessment->id)
            ->where('status', SiapAttempt::STATUS_IN_PROGRESS)
            ->latest('updated_at')
            ->first();

        if (! $draft) {
            $draft = SiapAttempt::create([
                'user_id' => $user?->id,
                'guest_token' => $user ? null : $guestToken,
                'siap_assessment_id' => $assessment->id,
                'status' => SiapAttempt::STATUS_IN_PROGRESS,
                'started_at' => now(),
            ]);
        }

        $answers = $draft->answers ?? [];
        $incomingAnswers = $request->input('answers', []);
        if (is_array($incomingAnswers)) {
            foreach ($incomingAnswers as $qId => $val) {
                if ($val !== null && $val !== '') {
                    $answers[(string) $qId] = $val;
                }
            }
        }

        $updateData = ['answers' => $answers];
        foreach (['participant_name', 'google_email', 'birth_date', 'address', 'whatsapp'] as $field) {
            if ($request->filled($field)) {
                $updateData[$field] = $request->input($field);
            }
        }

        $draft->update($updateData);

        return response()->json([
            'saved' => true,
            'answered_count' => count($answers),
        ]);
    }

    /**
     * Submit Assessment (requires biodata; prevents retake once completed).
     */
    public function submit(Request $request, SiapAssessment $assessment): RedirectResponse
    {
        if (! Auth::check()) {
            session()->put('url.intended', route('siap.take', $assessment));

            return redirect()->route('signup')
                ->with('info', 'Silakan daftar dan lengkapi data diri Anda terlebih dahulu sebelum mengerjakan asesmen.');
        }

        $user = Auth::user();
        $guestToken = $this->getGuestToken();

        $existingCompleted = $this->scopeActor(SiapAttempt::query(), $user, $guestToken)
            ->where('siap_assessment_id', $assessment->id)
            ->where('status', SiapAttempt::STATUS_COMPLETED)
            ->latest('completed_at')
            ->first();

        if ($existingCompleted) {
            return redirect()->route('siap.results', $existingCompleted)
                ->with('info', 'Anda sudah menyelesaikan '.$assessment->title.'.');
        }

        $assessment->load([
            'categories',
            'questions' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order'),
        ]);

        $validated = $request->validate([
            'participant_name' => 'required|string|max:255',
            'google_email' => [
                'required',
                'email',
                'max:255',
                function ($attribute, $value, $fail) {
                    if (! Str::endsWith(strtolower((string) $value), ['@gmail.com', '@googlemail.com'])) {
                        $fail('Email harus menggunakan akun Google (@gmail.com).');
                    }
                },
            ],
            'birth_date' => 'required|date',
            'address' => 'required|string|max:1000',
            'whatsapp' => 'required|string|max:30',
            'answers' => 'nullable|array',
        ]);

        if ($user) {
            $this->siapService->syncUserPersonalData($user, $validated);
        }

        $draft = $this->scopeActor(SiapAttempt::query(), $user, $guestToken)
            ->where('siap_assessment_id', $assessment->id)
            ->where('status', SiapAttempt::STATUS_IN_PROGRESS)
            ->latest('updated_at')
            ->first();

        $mergedAnswers = is_array($draft?->answers) ? $draft->answers : [];
        $submittedAnswers = $request->input('answers', []);
        if (is_array($submittedAnswers)) {
            foreach ($submittedAnswers as $qId => $val) {
                if ($val !== null && $val !== '') {
                    $mergedAnswers[(string) $qId] = $val;
                }
            }
        }

        if (count($mergedAnswers) < $assessment->questions->count()) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Harap jawab semua '.$assessment->questions->count().' pertanyaan sebelum melihat hasil.');
        }

        $computed = $this->siapService->calculateResults($assessment, $mergedAnswers);
        $isUnlocked = $this->siapService->userHasUnlockedAssessment($user, $assessment, $guestToken);
        $timeSpent = max(1, (int) $request->input('time_spent_seconds', 60));

        $attemptAttrs = [
            'user_id' => $user?->id,
            'guest_token' => $user ? null : $guestToken,
            'siap_assessment_id' => $assessment->id,
            'status' => SiapAttempt::STATUS_COMPLETED,
            'participant_name' => $validated['participant_name'],
            'google_email' => $validated['google_email'],
            'birth_place' => null,
            'birth_date' => $validated['birth_date'],
            'address' => $validated['address'],
            'whatsapp' => $validated['whatsapp'],
            'answers' => $mergedAnswers,
            'scores' => $computed['scores'],
            'dominant_profile' => $computed['dominant_profile'],
            'is_full_unlocked' => $isUnlocked,
            'unlocked_at' => $isUnlocked ? now() : null,
            'payment_amount' => $isUnlocked ? $this->resolvePaidAmount($draft, $assessment) : 0,
            'time_spent_seconds' => $timeSpent,
            'auto_submitted' => false,
            'started_at' => $draft?->started_at ?? now()->subSeconds($timeSpent),
            'completed_at' => now(),
        ];

        if ($draft) {
            $draft->update($attemptAttrs);
            $attempt = $draft->fresh();
        } else {
            $attempt = SiapAttempt::create($attemptAttrs);
        }

        if ($isUnlocked) {
            $this->siapService->issueCertificateIfEligible($attempt);
        }

        $this->siapService->sendResultEmail($attempt, $isUnlocked);

        if ($user) {
            try {
                $this->xpService->awardXp($user, 'quiz_passed', SiapAttempt::class, $attempt->id);
                app(AchievementService::class)->checkAndAward($user, AchievementService::TRIGGER_QUIZ_PASSED);
            } catch (\Throwable $e) {
                // XP / achievements should never block assessment completion
            }
        }

        $flashMessage = $isUnlocked
            ? 'Asesmen selesai! Laporan lengkap dan Sertifikat SIAP telah dibuka serta dikirim ke '.$attempt->google_email.'.'
            : 'Asesmen selesai! Hasil Preview telah dikirim ke '.$attempt->google_email.'. Buka hasil lengkap untuk melihat seluruh analisis dan sertifikat.';

        return redirect()->route('siap.results', $attempt)->with('success', $flashMessage);
    }

    /**
     * Super Finger Product Detail Page
     */
    public function superFinger(): View
    {
        $user = Auth::user();
        $guestToken = $this->getGuestToken();
        $pricing = $this->siapService->getPricing();
        $paidSuperFingerOrder = $this->superFingerService->findLatestPaidOrderForActor($user, $guestToken);
        $assessments = SiapAssessment::where('is_active', true)->orderBy('sort_order')->get();
        $isLocalDev = app()->environment('local');

        return view('pages.siap.super-finger', compact(
            'pricing',
            'paidSuperFingerOrder',
            'assessments',
            'isLocalDev'
        ));
    }

    /**
     * Local-dev-only shortcut (APP_ENV=local) to create/open a paid demo Super Finger order for testing.
     */
    public function superFingerLocalDemo(): RedirectResponse
    {
        abort_unless(app()->environment('local'), 404);

        $user = Auth::user();
        $guestToken = $this->getGuestToken();

        $order = $this->superFingerService->findLatestPaidOrderForActor($user, $guestToken);

        if (! $order) {
            $order = SiapOrder::create([
                'user_id' => $user?->id,
                'guest_token' => $user ? null : $guestToken,
                'product_type' => SiapOrder::PRODUCT_SUPER_FINGER,
                'product_name' => 'Super Finger Assessment (Local Dev)',
                'participant_name' => $user?->name ?: 'Peserta Local Dev',
                'email' => $user?->email ?: 'local-dev@1langkah.test',
                'parent_whatsapp' => $user?->phone ?: '081234567890',
                'parental_consent' => true,
                'payment_method' => 'local_dev',
                'normal_price' => 0,
                'discount_amount' => 0,
                'final_price' => 0,
                'status' => SiapOrder::STATUS_PAID,
                'redeem_code' => $this->siapService->generateRedeemCode(),
                'redeem_status' => SiapOrder::REDEEM_UNUSED,
                'paid_at' => now(),
            ]);
        }

        return redirect()->route('siap.super-finger.scan', $order)
            ->with('success', 'Mode Local Dev aktif: order simulasi Super Finger siap diuji.');
    }

    /**
     * Paid-gated Super Finger Mobile Camera Scanner Page.
     */
    public function superFingerScan(Request $request, ?SiapOrder $order = null): View|RedirectResponse
    {
        $user = Auth::user();
        $guestToken = $this->getGuestToken();

        if (! $order) {
            $order = $this->superFingerService->findLatestPaidOrderForActor($user, $guestToken);
            if (! $order) {
                return redirect()->route('siap.super-finger')
                    ->with('error', 'Akses pemindaian Super Finger terbuka setelah pembayaran Super Finger atau Paket Lengkap SIAP.');
            }
        } else {
            if (! $request->hasValidSignature() && ! $this->actorOwns($order, $user, $guestToken)) {
                abort(403);
            }
        }

        if (! $order->canAccessSuperFingerScan()) {
            return redirect()->route('siap.super-finger')
                ->with('error', 'Pesanan ini belum berstatus lunas atau tidak mencakup akses Super Finger.');
        }

        $mobileScanUrl = URL::temporarySignedRoute('siap.super-finger.scan', now()->addHours(24), [
            'order' => $order->id,
        ]);
        $saveScanUrl = URL::temporarySignedRoute('siap.super-finger.save', now()->addHours(24), [
            'order' => $order->id,
        ]);

        $assessments = SiapAssessment::where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->keyBy('slug');

        $actorCompletedAttempts = SiapAttempt::query()
            ->where('status', SiapAttempt::STATUS_COMPLETED)
            ->where(function ($query) use ($order, $user, $guestToken) {
                if ($order->user_id) {
                    $query->where('user_id', $order->user_id);
                } elseif ($order->guest_token) {
                    $query->where('guest_token', $order->guest_token);
                } elseif ($user) {
                    $query->where('user_id', $user->id);
                } else {
                    $query->where('guest_token', $guestToken);
                }
            })
            ->latest('completed_at')
            ->get()
            ->keyBy('siap_assessment_id');

        $miAssessment = $assessments->get('multiple-intelligence');
        $psychoAssessment = $assessments->get('psycho-geometric');
        $miAttempt = $miAssessment ? $actorCompletedAttempts->get($miAssessment->id) : null;
        $psychoAttempt = $psychoAssessment ? $actorCompletedAttempts->get($psychoAssessment->id) : null;

        $order->loadMissing(['user', 'attempt']);
        $prefilledBirthDate = $this->superFingerService->resolveActorBirthDate($order, $user);

        $isLocalDev = app()->environment('local');
        $isSimulation = session()->has(SiapSimulationService::SESSION_KEY);
        $canUseTestBypass = $isLocalDev || $isSimulation || ($user?->hasSiapPaymentBypass() ?? false);

        return view('pages.siap.super-finger-scan', [
            'order' => $order,
            'mobileScanUrl' => $mobileScanUrl,
            'saveScanUrl' => $saveScanUrl,
            'existingResult' => $order->super_finger_result,
            'fingerLabels' => SuperFingerService::FINGER_LABELS,
            'miAssessment' => $miAssessment,
            'psychoAssessment' => $psychoAssessment,
            'miAttempt' => $miAttempt,
            'psychoAttempt' => $psychoAttempt,
            'prefilledBirthDate' => $prefilledBirthDate,
            'needsBirthDate' => empty($prefilledBirthDate),
            'isLocalDev' => $isLocalDev,
            'isSimulation' => $isSimulation,
            'canUseTestBypass' => $canUseTestBypass,
        ]);
    }

    /**
     * Save client-computed non-biometric Super Finger metrics & return Psycho Geometric initial indication.
     */
    public function saveSuperFingerScan(Request $request, SiapOrder $order): JsonResponse
    {
        $user = Auth::user();
        $guestToken = $this->getGuestToken();

        if (! $request->hasValidSignature() && ! $this->actorOwns($order, $user, $guestToken)) {
            abort(403);
        }

        if (! $order->canAccessSuperFingerScan()) {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan ini belum berstatus lunas atau tidak mencakup akses Super Finger.',
            ], 403);
        }

        $order->loadMissing(['user', 'attempt']);
        $existingBirthDate = $this->superFingerService->resolveActorBirthDate($order, $user);

        $validated = $request->validate([
            'ridge_density' => 'required|numeric|min:0|max:100',
            'curvature_score' => 'required|numeric|min:0|max:100',
            'symmetry_ratio' => 'required|numeric|min:0|max:100',
            'sharpness_score' => 'required|numeric|min:0|max:100',
            'finger_label' => 'required|in:all_ten,thumb_right,index_right,middle_right,ring_right,pinky_right,thumb_left,index_left,middle_left,ring_left,pinky_left',
            'fingers_captured' => 'nullable|integer|min:1|max:10',
            'visual_signature_hash' => 'nullable|string|max:64',
            'birth_date' => $existingBirthDate
                ? 'nullable|date|before_or_equal:today'
                : 'required|date|before_or_equal:today',
        ], [
            'birth_date.required' => 'Tanggal lahir wajib diisi terlebih dahulu sebelum memulai pemindaian.',
        ]);

        $effectiveBirthDate = $existingBirthDate
            ?: Carbon::parse($validated['birth_date'])->format('Y-m-d');

        if (! $existingBirthDate && $effectiveBirthDate) {
            $targetUser = $order->user ?: $user;
            if ($targetUser && empty($targetUser->birth_date)) {
                $targetUser->update(['birth_date' => $effectiveBirthDate]);
            }
            session(['siap_sf_birth_date' => $effectiveBirthDate]);
        }

        $result = $this->superFingerService->analyzeAndPersist($order, $validated, $effectiveBirthDate);

        return response()->json([
            'success' => true,
            'result' => $result,
        ]);
    }

    /**
     * Hasil Asesmen Page (Free blurred #2..N paywall vs Full unlocked report + Recommendations table).
     */
    public function results(?SiapAttempt $attempt = null): View
    {
        $user = Auth::user();
        $guestToken = $this->getGuestToken();

        if ($attempt && ! $this->actorOwns($attempt, $user, $guestToken)) {
            abort(403);
        }

        $completedAttempts = SiapAttempt::with('assessment')
            ->where('status', SiapAttempt::STATUS_COMPLETED)
            ->where(function ($q) use ($attempt, $user, $guestToken) {
                if ($attempt && $attempt->user_id) {
                    $q->where('user_id', $attempt->user_id);
                } elseif ($attempt && $attempt->guest_token) {
                    $q->where('guest_token', $attempt->guest_token);
                } elseif ($user) {
                    $q->where('user_id', $user->id);
                } else {
                    $q->where('guest_token', $guestToken);
                }
            })
            ->latest('completed_at')
            ->get();

        if (! $attempt) {
            $attempt = $completedAttempts->first();
        }

        if (! $attempt) {
            return view('pages.siap.results', [
                'attempt' => null,
                'completedAttempts' => $completedAttempts,
                'scores' => [],
                'categoriesBySlug' => collect(),
                'recommendations' => [],
                'certificate' => null,
                'pricing' => $this->siapService->getPricing(),
            ]);
        }

        $attempt->load(['assessment.categories', 'certificate']);
        $scores = $attempt->scores ?? [];
        $categoriesBySlug = $attempt->assessment?->categories?->keyBy('slug') ?? collect();

        $recommendations = $attempt->is_full_unlocked
            ? $this->siapService->buildRecommendations($attempt->assessment, $scores)
            : [];

        $certificate = $attempt->is_full_unlocked
            ? ($attempt->certificate ?: $this->siapService->issueCertificateIfEligible($attempt))
            : null;

        $pricing = $this->siapService->getPricing();

        return view('pages.siap.results', compact(
            'attempt',
            'completedAttempts',
            'scores',
            'categoriesBySlug',
            'recommendations',
            'certificate',
            'pricing'
        ));
    }

    /**
     * Tukar kode bulk sekolah sekali pakai untuk membuka hasil lengkap & sertifikat.
     */
    public function redeemBulkCode(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $participant = $user ? null : app(SiapParticipantAuthService::class)->currentParticipant();

        if (! $user && ! $participant) {
            return redirect()->route('signup')
                ->with('info', 'Silakan daftar atau masuk akun terlebih dahulu sebelum menukar kode peserta.');
        }

        $validated = $request->validate([
            'code' => 'required|string|max:32',
            'attempt_id' => 'nullable|integer',
        ], [
            'code.required' => 'Masukkan kode peserta terlebih dahulu.',
        ]);

        $code = strtoupper(trim($validated['code']));

        $item = SiapBulkBatchItem::with(['batch', 'assessment', 'order'])
            ->where('code', $code)
            ->first();

        if (! $item) {
            return back()->withInput()
                ->with('error', "Kode {$code} tidak ditemukan. Pastikan kode yang dimasukkan sudah benar.");
        }

        if ($item->status === SiapBulkBatchItem::STATUS_USED || $item->used_at !== null) {
            return back()->withInput()
                ->with('error', "Kode {$code} sudah pernah digunakan. Satu kode hanya berlaku satu kali.");
        }

        if (! $item->isUsable() || ! $item->batch?->isPaid()) {
            return back()->withInput()
                ->with('error', "Kode {$code} belum aktif atau pembayaran batch belum dikonfirmasi.");
        }

        if (! empty($validated['attempt_id'])) {
            $attempt = SiapAttempt::with('assessment')->find((int) $validated['attempt_id']);

            if (! $attempt) {
                return back()->withInput()
                    ->with('error', 'Data hasil asesmen tidak ditemukan.');
            }

            if ($user) {
                if (! $this->actorOwns($attempt, $user, $this->getGuestToken())) {
                    abort(403);
                }
            } elseif ((int) $attempt->siap_participant_id !== (int) $participant->id) {
                abort(403);
            }

            if (! $attempt->isCompleted()) {
                return back()->withInput()
                    ->with('error', 'Selesaikan asesmen terlebih dahulu sebelum menukar kode.');
            }

            if ($item->siap_assessment_id !== null && (int) $attempt->siap_assessment_id !== (int) $item->siap_assessment_id) {
                $expectedTitle = $item->assessment?->title ?? 'asesmen lain';

                return back()->withInput()
                    ->with('error', "Kode ini diperuntukkan untuk asesmen {$expectedTitle}, tidak sesuai dengan asesmen yang sedang Anda buka.");
            }
        } else {
            $attemptQuery = SiapAttempt::with('assessment')
                ->where('status', SiapAttempt::STATUS_COMPLETED);

            if ($user) {
                $attemptQuery->where('user_id', $user->id);
            } else {
                $attemptQuery->where('siap_participant_id', $participant->id);
            }

            if ($item->siap_assessment_id !== null) {
                $attemptQuery->where('siap_assessment_id', $item->siap_assessment_id);
            }

            $attempt = $attemptQuery->latest('completed_at')->first();

            if (! $attempt) {
                $expectedTitle = $item->assessment?->title ?? 'SIAP';

                return back()->withInput()
                    ->with('error', "Anda belum menyelesaikan asesmen {$expectedTitle} yang sesuai dengan kode ini. Selesaikan asesmen terlebih dahulu.");
            }
        }

        $candidateNames = $user
            ? [$attempt->participant_name, $user->name]
            : [$attempt->participant_name, $participant->full_name];

        if (! $item->matchesParticipantName(...$candidateNames)) {
            return back()->withInput()
                ->with('error', 'Kode ini terdaftar atas nama lain dan tidak cocok dengan nama peserta Anda.');
        }

        $alreadyUnlocked = $participant
            ? ($attempt->is_full_unlocked && $attempt->is_shared_with_participant)
            : $attempt->is_full_unlocked;

        if ($alreadyUnlocked) {
            return back()->with('info', 'Hasil lengkap untuk asesmen ini sudah terbuka. Kode Anda belum terpakai.');
        }

        $redeemed = DB::transaction(function () use ($item, $attempt, $user, $participant): ?SiapOrder {
            $lockedItem = SiapBulkBatchItem::with('batch')
                ->whereKey($item->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedItem || ! $lockedItem->isUsable() || ! $lockedItem->batch?->isPaid()) {
                return null;
            }

            $assessment = $attempt->assessment;
            $normalPrice = (int) ($assessment?->normal_price ?? 150000);
            $finalPrice = (int) $lockedItem->batch->price_per_seat_idr;
            $discountAmount = max(0, $normalPrice - $finalPrice);

            $orderPayload = [
                'user_id' => $user?->id ?? $attempt->user_id,
                'siap_assessment_id' => $attempt->siap_assessment_id,
                'siap_attempt_id' => $attempt->id,
                'participant_name' => $attempt->participant_name ?? $user?->name ?? $participant?->full_name ?? $lockedItem->participant_name,
                'email' => $attempt->google_email ?? $user?->email ?? $participant?->email ?? '-',
                'parent_whatsapp' => Str::limit($attempt->whatsapp ?? $user?->phone ?? $participant?->phone ?? '-', 32, ''),
                'parental_consent' => true,
            ];

            $order = $lockedItem->siap_order_id ? SiapOrder::find($lockedItem->siap_order_id) : null;

            if ($order) {
                $order->update($orderPayload);
            } else {
                $order = SiapOrder::create(array_merge($orderPayload, [
                    'product_type' => SiapOrder::PRODUCT_ASSESSMENT_FULL,
                    'product_name' => 'Asesmen Lengkap SIAP — '.($assessment?->title ?? 'SIAP').' ('.$lockedItem->batch->school_name.')',
                    'payment_method' => 'manual_bulk',
                    'normal_price' => $normalPrice,
                    'discount_amount' => $discountAmount,
                    'final_price' => $finalPrice,
                    'status' => SiapOrder::STATUS_PAID,
                    'paid_at' => $lockedItem->batch->paid_at ?? now(),
                ]));
            }

            $lockedItem->siap_order_id = $order->id;
            if ($user) {
                $lockedItem->markUsed($user);
            } else {
                $lockedItem->forceFill([
                    'status' => SiapBulkBatchItem::STATUS_USED,
                    'used_at' => now(),
                    'used_by_user_id' => null,
                    'siap_order_id' => $order->id,
                ])->save();
            }

            return $order;
        });

        if (! $redeemed) {
            return back()->withInput()
                ->with('error', "Kode {$code} sudah pernah digunakan. Satu kode hanya berlaku satu kali.");
        }

        $this->siapService->fulfillPaidOrder($redeemed);

        if ($participant) {
            $attempt->update([
                'is_full_unlocked' => true,
                'unlocked_at' => $attempt->unlocked_at ?? now(),
                'is_shared_with_participant' => true,
                'shared_at' => $attempt->shared_at ?? now(),
            ]);
            $this->siapService->issueCertificateIfEligible($attempt->fresh());

            return redirect()->route('siap.participant.report', $attempt)
                ->with('success', "Kode {$code} berhasil digunakan! Hasil lengkap dan sertifikat Anda sudah terbuka.");
        }

        return redirect()->route('siap.results', $attempt)
            ->with('success', "Kode {$code} berhasil digunakan! Hasil lengkap, sertifikat digital, dan PDF hasil Anda sudah terbuka.");
    }

    /**
     * Halaman cetak / simpan PDF hasil lengkap asesmen untuk peserta.
     */
    public function exportAttemptPdf(SiapAttempt $attempt): View|RedirectResponse
    {
        $user = Auth::user();
        $guestToken = $this->getGuestToken();
        $participant = $user ? null : app(SiapParticipantAuthService::class)->currentParticipant();

        $isOwned = $this->actorOwns($attempt, $user, $guestToken)
            || ($participant !== null && (int) $attempt->siap_participant_id === (int) $participant->id);

        abort_unless($isOwned, 403);

        if (! $attempt->isCompleted() || ! $attempt->is_full_unlocked) {
            return redirect()->route('siap.results', $attempt)
                ->with('error', 'PDF hasil lengkap hanya tersedia setelah hasil asesmen terbuka.');
        }

        $attempt->load(['assessment.categories', 'user', 'certificate']);
        $scores = $attempt->scores ?? [];
        $categoriesBySlug = $attempt->assessment?->categories?->keyBy('slug') ?? collect();
        $recommendations = $this->siapService->buildRecommendations($attempt->assessment, $scores);
        $certificate = $attempt->certificate ?: $this->siapService->issueCertificateIfEligible($attempt);

        return view('exports.siap-attempt-pdf', compact(
            'attempt',
            'scores',
            'categoriesBySlug',
            'recommendations',
            'certificate'
        ));
    }

    /**
     * Checkout Page for SIAP Products (`assessment_full`, `super_finger`, `bundle_siap`).
     */
    public function checkout(Request $request, string $product): View|RedirectResponse
    {
        $user = Auth::user();
        $guestToken = $this->getGuestToken();
        $resolved = $this->resolveCheckoutProduct($request, $product, $user, $guestToken);

        if (! $resolved) {
            return redirect()->route('siap.index')->with('error', 'Produk asesmen tidak ditemukan.');
        }

        $activePromos = PromoCode::siap()->available()->latest()->take(5)->get();

        $lastAttemptInfo = $this->scopeActor(SiapAttempt::query(), $user, $guestToken)
            ->whereNotNull('participant_name')
            ->latest()
            ->first();

        return view('pages.siap.checkout', [
            'user' => $user,
            'productType' => $product,
            'productName' => $resolved['name'],
            'productSubtitle' => $resolved['subtitle'],
            'normalPrice' => $resolved['normal_price'],
            'assessment' => $resolved['assessment'],
            'attempt' => $resolved['attempt'],
            'activePromos' => $activePromos,
            'lastAttemptInfo' => $lastAttemptInfo,
            'isPaymentBypassAccount' => (bool) ($user && $user->hasSiapPaymentBypass()),
        ]);
    }

    /**
     * AJAX: Validate PromoCode for SIAP checkout.
     */
    public function applyPromo(Request $request, string $product): JsonResponse
    {
        $user = Auth::user();
        $guestToken = $this->getGuestToken();
        $resolved = $this->resolveCheckoutProduct($request, $product, $user, $guestToken);
        if (! $resolved) {
            return response()->json(['valid' => false, 'message' => 'Produk tidak valid.'], 404);
        }

        $code = strtoupper(trim((string) $request->input('promo_code')));
        $basePrice = (float) $resolved['normal_price'];

        if ($code === '') {
            return response()->json([
                'valid' => false,
                'message' => 'Masukkan kode diskon terlebih dahulu.',
            ], 422);
        }

        $promo = PromoCode::whereRaw('UPPER(code) = ?', [$code])->first();
        if (! $promo || ! $promo->isValid()) {
            return response()->json([
                'valid' => false,
                'message' => 'Kode diskon tidak ditemukan atau sudah tidak berlaku.',
            ], 422);
        }

        if (! $promo->appliesToProduct($product)) {
            return response()->json([
                'valid' => false,
                'message' => 'Kode voucher ini tidak berlaku untuk produk yang dipilih.',
            ], 422);
        }

        if ($promo->min_purchase && $basePrice < (float) $promo->min_purchase) {
            return response()->json([
                'valid' => false,
                'message' => 'Minimal transaksi untuk kode ini adalah Rp'.number_format((float) $promo->min_purchase, 0, ',', '.').'.',
            ], 422);
        }

        if ($promo->type === PromoCode::TYPE_FINAL_PRICE) {
            $finalPrice = (int) round($promo->calculateFinalPrice($basePrice));
            $discount = max(0, (int) $basePrice - $finalPrice);
        } else {
            $discount = (int) round($promo->calculateDiscount($basePrice));
            $finalPrice = max(0, (int) $basePrice - $discount);
        }

        return response()->json([
            'valid' => true,
            'code' => $promo->code,
            'name' => $promo->name,
            'type_label' => $promo->type_label,
            'base_price' => (int) $basePrice,
            'discount' => $discount,
            'final_price' => $finalPrice,
            'formatted_discount' => '- Rp'.number_format($discount, 0, ',', '.'),
            'formatted_final' => 'Rp'.number_format($finalPrice, 0, ',', '.'),
            'message' => "Kode diskon {$promo->code} ({$promo->name}) berhasil diterapkan!",
        ]);
    }

    /**
     * Process SIAP Checkout (supports Mock instant fulfillment + Xendit gateway + PromoCode, for guests and auth users).
     */
    public function processCheckout(Request $request, string $product): RedirectResponse
    {
        $user = Auth::user();
        $guestToken = $this->getGuestToken();
        $resolved = $this->resolveCheckoutProduct($request, $product, $user, $guestToken);

        if (! $resolved) {
            return redirect()->route('siap.index')->with('error', 'Produk asesmen tidak valid.');
        }

        $validated = $request->validate([
            'participant_name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'parent_whatsapp' => 'required|string|max:30',
            'parental_consent' => 'accepted',
            'promo_code' => 'nullable|string|max:50',
        ], [
            'parental_consent.accepted' => 'Persetujuan peserta / orang tua atau wali wajib dicentang.',
        ]);

        $isSimulation = session()->has('siap_simulation');
        $isPaymentBypass = (bool) ($user && $user->hasSiapPaymentBypass());
        $basePrice = (float) $resolved['normal_price'];
        $code = strtoupper(trim((string) ($validated['promo_code'] ?? '')));
        $promoDiscount = 0;
        $appliedPromo = null;

        if (! $isPaymentBypass && $code !== '') {
            $promo = PromoCode::whereRaw('UPPER(code) = ?', [$code])->first();
            $redirectParams = array_filter([
                'product' => $product,
                'assessment' => $resolved['assessment']?->id,
                'attempt' => $resolved['attempt']?->id,
            ]);

            if (! $promo || ! $promo->isValid()) {
                return redirect()->route('siap.checkout', $redirectParams)
                    ->with('error', 'Kode voucher tidak ditemukan atau sudah tidak berlaku.');
            }

            if (! $promo->appliesToProduct($product)) {
                return redirect()->route('siap.checkout', $redirectParams)
                    ->with('error', 'Kode voucher ini tidak berlaku untuk produk yang dipilih.');
            }

            if ($promo->min_purchase && $basePrice < (float) $promo->min_purchase) {
                return redirect()->route('siap.checkout', $redirectParams)
                    ->with('error', 'Minimal transaksi untuk kode ini adalah Rp'.number_format((float) $promo->min_purchase, 0, ',', '.').'.');
            }

            if ($promo->type === PromoCode::TYPE_FINAL_PRICE) {
                $finalPrice = (int) round($promo->calculateFinalPrice($basePrice));
                $promoDiscount = max(0, (int) $basePrice - $finalPrice);
            } else {
                $promoDiscount = (int) round($promo->calculateDiscount($basePrice));
            }

            $appliedPromo = $promo;
            if (! $isSimulation) {
                $promo->incrementUsage();
            }
        }

        $finalAmount = $isPaymentBypass ? 0 : max(0, (int) $basePrice - $promoDiscount);
        $totalDiscount = $isPaymentBypass
            ? (int) $resolved['normal_price']
            : $promoDiscount;
        $paymentMethod = $isPaymentBypass
            ? 'qr_simulation_bypass'
            : ($finalAmount === 0 ? 'promo' : ($isSimulation ? 'xendit_sandbox' : config('payment.driver', 'xendit')));

        $order = SiapOrder::create([
            'user_id' => $user?->id,
            'guest_token' => $user ? null : $guestToken,
            'siap_assessment_id' => $resolved['assessment']?->id,
            'siap_attempt_id' => $resolved['attempt']?->id,
            'promo_code_id' => $appliedPromo?->id,
            'product_type' => $product,
            'product_name' => $resolved['name'],
            'participant_name' => $validated['participant_name'],
            'email' => $validated['email'],
            'parent_whatsapp' => $validated['parent_whatsapp'],
            'parental_consent' => true,
            'payment_method' => $paymentMethod,
            'normal_price' => $resolved['normal_price'],
            'discount_amount' => $totalDiscount,
            'final_price' => $finalAmount,
            'status' => SiapOrder::STATUS_PENDING,
        ]);

        $paymentService = app(PaymentService::class);
        $metadata = [
            'siap_order_id' => $order->id,
            'product_type' => $product,
            'assessment_id' => $resolved['assessment']?->id,
            'attempt_id' => $resolved['attempt']?->id,
            'payment_method' => $order->payment_method,
            'promo_code' => $appliedPromo?->code,
            'promo_discount' => $promoDiscount,
            'customer_name' => $order->participant_name,
            'customer_email' => $order->email,
            'customer_phone' => $order->parent_whatsapp,
            'use_sandbox' => $isSimulation,
            'is_sandbox' => $isSimulation,
            'is_simulation' => $isSimulation || $isPaymentBypass,
        ];

        if ($finalAmount > 0 && ($isSimulation || ! $paymentService->isMockDriver())) {
            $paymentResult = $isSimulation
                ? app(XenditPaymentDriver::class)->createPayment(
                    $user,
                    'siap_order',
                    $order->id,
                    $finalAmount,
                    $resolved['name'],
                    $metadata
                )
                : $paymentService->createPayment(
                    $user,
                    'siap_order',
                    $order->id,
                    $finalAmount,
                    $resolved['name'],
                    $metadata
                );

            if (! $paymentResult['success']) {
                return redirect()->route('siap.checkout', array_filter([
                    'product' => $product,
                    'assessment' => $resolved['assessment']?->id,
                    'attempt' => $resolved['attempt']?->id,
                ]))->with('error', $paymentResult['error'] ?? 'Gagal membuat invoice pembayaran Xendit.');
            }

            if (! empty($paymentResult['external_id'])) {
                $tx = PaymentTransaction::where('external_id', $paymentResult['external_id'])->first();
                if ($tx) {
                    $order->update(['payment_transaction_id' => $tx->id]);
                }
            }

            if (($isSimulation || $paymentService->requiresRedirect()) && ! empty($paymentResult['checkout_url'])) {
                return redirect($paymentResult['checkout_url']);
            }

            return redirect()->route('siap.checkout', ['product' => $product])
                ->with('error', 'Unable to process payment.');
        }

        // Mock payment driver, payment bypass simulation account, or 100% promo discount
        $txDriver = $isPaymentBypass ? 'qr_simulation_bypass' : ($finalAmount === 0 ? 'promo' : 'mock');
        $txPrefix = $isPaymentBypass ? 'SIM-BYPASS-' : ($finalAmount === 0 ? 'FREE-SIAP-' : 'MOCK-SIAP-');

        $tx = PaymentTransaction::create([
            'user_id' => $user?->id,
            'external_id' => $txPrefix.strtoupper(Str::random(8)),
            'payment_id' => 'PAY-'.strtoupper(Str::random(10)),
            'driver' => $txDriver,
            'item_type' => SiapOrder::class,
            'item_id' => $order->id,
            'amount' => $finalAmount,
            'status' => 'PAID',
            'item_name' => $resolved['name'],
            'metadata' => $metadata,
            'paid_at' => now(),
        ]);

        $order->update(['payment_transaction_id' => $tx->id]);
        $this->siapService->fulfillPaidOrder($order);

        if ($product === SiapOrder::PRODUCT_ASSESSMENT_FULL && $resolved['attempt']) {
            return redirect()->route('siap.results', $resolved['attempt'])
                ->with('success', 'Pembayaran berhasil! Seluruh hasil analisis & Sertifikat Asesmen SIAP kini terbuka.');
        }

        return redirect()->route('siap.order.success', $order)
            ->with('success', 'Pembayaran '.$resolved['name'].' berhasil!');
    }

    /**
     * Payment Success & Redeem Code Display Page.
     */
    public function orderSuccess(Request $request, SiapOrder $order): View
    {
        $user = Auth::user();
        $guestToken = $this->getGuestToken();

        if (! $request->hasValidSignature() && ! $this->actorOwns($order, $user, $guestToken)) {
            abort(403);
        }

        if ($order->status === SiapOrder::STATUS_PENDING && $order->payment_transaction_id) {
            $tx = PaymentTransaction::find($order->payment_transaction_id);
            if ($tx && $tx->driver === 'xendit') {
                $statusResult = app(XenditPaymentDriver::class)
                    ->getPaymentStatus($tx->external_id);
                $remoteStatus = strtoupper((string) ($statusResult['status'] ?? ''));

                if (! empty($statusResult['success']) && in_array($remoteStatus, ['PAID', 'SETTLED'], true)) {
                    $tx->update([
                        'status' => 'PAID',
                        'paid_at' => $tx->paid_at ?? now(),
                    ]);
                    $this->siapService->fulfillPaidOrder($order);
                    $order->refresh();
                }
            }
        }

        $order->load(['assessment', 'attempt']);

        $hasCompletedAnyAssessment = $this->scopeActor(SiapAttempt::query(), $order->user, (string) ($order->guest_token ?: $guestToken))
            ->where('status', SiapAttempt::STATUS_COMPLETED)
            ->exists();

        $firstAssessment = SiapAssessment::where('is_active', true)->orderBy('sort_order')->first();

        return view('pages.siap.success', compact(
            'order',
            'hasCompletedAnyAssessment',
            'firstAssessment'
        ));
    }

    /**
     * Sertifikat Asesmen & Purchase History Page.
     */
    public function certificates(): View
    {
        $user = Auth::user();
        $guestToken = $this->getGuestToken();

        $actorAttemptIds = $this->scopeActor(SiapAttempt::query(), $user, $guestToken)
            ->pluck('id');

        $certificates = $actorAttemptIds->isNotEmpty()
            ? Certificate::where('certifiable_type', SiapAttempt::class)
                ->whereIn('certifiable_id', $actorAttemptIds)
                ->with('certifiable.assessment')
                ->latest('issued_date')
                ->get()
            : collect();

        $orders = $this->scopeActor(SiapOrder::query(), $user, $guestToken)
            ->with(['assessment', 'attempt'])
            ->latest()
            ->get();

        $firstAssessment = SiapAssessment::where('is_active', true)->orderBy('sort_order')->first();

        return view('pages.siap.certificates', compact(
            'user',
            'certificates',
            'orders',
            'firstAssessment'
        ));
    }

    /**
     * Printable SIAP Assessment Certificate View.
     */
    public function printCertificate(Certificate $certificate): View
    {
        if ($certificate->certifiable_type !== SiapAttempt::class) {
            abort(404);
        }

        $certificate->load('certifiable.assessment', 'user');
        $attempt = $certificate->certifiable;
        $user = Auth::user();
        $guestToken = $this->getGuestToken();

        if (! $attempt || ! $this->actorOwns($attempt, $user, $guestToken)) {
            abort(403);
        }

        return view('pages.siap.certificate-print', compact('certificate'));
    }

    /**
     * Nominal yang benar-benar dibayar untuk sebuah attempt.
     *
     * Diambil dari order SIAP berstatus paid. Bila order belum ada (misalnya
     * peserta sudah punya akses dari sebelumnya), memakai harga normal produk.
     */
    private function resolvePaidAmount(?SiapAttempt $attempt, SiapAssessment $assessment): int
    {
        $paidOrder = $attempt
            ? SiapOrder::where('siap_attempt_id', $attempt->id)
                ->where('status', SiapOrder::STATUS_PAID)
                ->latest('id')
                ->first()
            : null;

        if ($paidOrder) {
            return (int) $paidOrder->final_price;
        }

        return (int) ($assessment->normal_price ?: 150000);
    }

    /**
     * Resolve product pricing & context for SIAP checkout.
     *
     * `normal_price` adalah satu-satunya harga produk. Harga akhir hanya bisa
     * lebih rendah melalui kode voucher bertipe "harga final" (lihat
     * {@see applyPromo()} dan {@see processCheckout()}).
     *
     * @return array{name: string, subtitle: string, normal_price: int, assessment: ?SiapAssessment, attempt: ?SiapAttempt}|null
     */
    private function resolveCheckoutProduct(Request $request, string $product, ?User $user, string $guestToken): ?array
    {
        $pricing = $this->siapService->getPricing();

        if ($product === SiapOrder::PRODUCT_ASSESSMENT_FULL) {
            $attemptId = $request->query('attempt') ?? $request->input('attempt_id');
            $attempt = $attemptId
                ? $this->scopeActor(SiapAttempt::query(), $user, $guestToken)->with('assessment')->find($attemptId)
                : null;

            $assessmentId = $request->query('assessment') ?? $request->input('assessment_id') ?? $attempt?->siap_assessment_id;
            $assessment = $assessmentId
                ? SiapAssessment::find($assessmentId)
                : SiapAssessment::where('is_active', true)->orderBy('sort_order')->first();

            if (! $assessment) {
                return null;
            }

            return [
                'name' => $assessment->title.' – Full Result',
                'subtitle' => 'Buka seluruh diagram dominasi, analisis lengkap setiap dimensi, rekomendasi belajar-karier, dan Sertifikat Asesmen SIAP.',
                'normal_price' => (int) ($assessment->normal_price ?: 150000),
                'assessment' => $assessment,
                'attempt' => $attempt,
            ];
        }

        if ($product === SiapOrder::PRODUCT_SUPER_FINGER) {
            return [
                'name' => 'Super Finger Assessment',
                'subtitle' => 'Analisis sidik jari di lokasi mitra resmi 1Langkah. Kode redeem diterbitkan otomatis setelah pembayaran.',
                'normal_price' => $pricing['super_finger_normal'],
                'assessment' => null,
                'attempt' => null,
            ];
        }

        if ($product === SiapOrder::PRODUCT_BUNDLE) {
            $attemptId = $request->query('attempt') ?? $request->input('attempt_id');
            $attempt = $attemptId
                ? $this->scopeActor(SiapAttempt::query(), $user, $guestToken)->with('assessment')->find($attemptId)
                : null;

            return [
                'name' => 'Paket Lengkap SIAP',
                'subtitle' => 'Paket lengkap: Full Result asesmen, Super Finger redeem code, sertifikat & merchandise, 1 sesi mentoring (2 jam), mapping karier-akademisi, dan voucher kursus.',
                'normal_price' => $pricing['bundle_price'],
                'assessment' => $attempt?->assessment,
                'attempt' => $attempt,
            ];
        }

        return null;
    }

    /**
     * Pre-populate realistic answers for every active question during Admin Simulation Mode.
     *
     * @return array<int, int|string>
     */
    private function buildSimulationAnswers(SiapAssessment $assessment): array
    {
        $answers = [];
        $questions = $assessment->questions->values();

        if ($assessment->isForcedChoice()) {
            $pattern = [0, 1, 0, 2, 0, 3, 4];
            foreach ($questions as $idx => $question) {
                $options = is_array($question->options) ? array_values($question->options) : [];
                if ($options === []) {
                    continue;
                }
                $pickIdx = $pattern[$idx % count($pattern)] % count($options);
                $answers[$question->id] = $options[$pickIdx]['key'] ?? 'A';
            }

            return $answers;
        }

        $likertPattern = [4, 4, 3, 2, 3, 4, 2, 3];
        foreach ($questions as $idx => $question) {
            $answers[$question->id] = $likertPattern[$idx % count($likertPattern)];
        }

        return $answers;
    }
}
