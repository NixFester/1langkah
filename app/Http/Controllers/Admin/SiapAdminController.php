<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Option;
use App\Models\PaymentTransaction;
use App\Models\PromoCode;
use App\Models\SiapAssessment;
use App\Models\SiapAttempt;
use App\Models\SiapOrder;
use App\Models\SiapQuestion;
use App\Services\SiapAssessmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SiapAdminController extends Controller
{
    public function __construct(private SiapAssessmentService $siapService) {}

    /**
     * Manage SIAP Dashboard (Config & Pricing, Participant Results, Redeem & Orders, Promo Codes)
     */
    public function index(Request $request): View
    {
        $assessments = SiapAssessment::withCount(['questions', 'attempts'])
            ->orderBy('sort_order')
            ->get();

        $selectedAssessmentId = $request->query('assessment_id');
        $currentAssessment = $selectedAssessmentId
            ? $assessments->firstWhere('id', (int) $selectedAssessmentId)
            : $assessments->first();

        $pricing = $this->siapService->getPricing();
        $promoCodes = PromoCode::siap()
            ->where('type', '!=', PromoCode::TYPE_FINAL_PRICE)
            ->latest()
            ->get();

        $attemptsQuery = SiapAttempt::with(['user', 'assessment', 'partner', 'participant'])
            ->where('status', SiapAttempt::STATUS_COMPLETED)
            ->when($request->filled('assessment_filter'), function ($q) use ($request) {
                $q->where('siap_assessment_id', (int) $request->input('assessment_filter'));
            })
            ->when($request->filled('payment_status'), function ($q) use ($request) {
                if ($request->input('payment_status') === 'paid') {
                    $q->where('is_full_unlocked', true);
                } elseif ($request->input('payment_status') === 'preview') {
                    $q->where('is_full_unlocked', false);
                }
            })
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = trim((string) $request->input('search'));
                $numericId = preg_replace('/^SIAP-/i', '', $search);
                $q->where(function ($sub) use ($search, $numericId) {
                    $sub->where('participant_name', 'like', "%{$search}%")
                        ->orWhere('google_email', 'like', "%{$search}%")
                        ->orWhere('whatsapp', 'like', "%{$search}%")
                        ->orWhere('address', 'like', "%{$search}%");
                    if (is_numeric($numericId)) {
                        $sub->orWhere('id', (int) $numericId)
                            ->orWhere('user_id', (int) $numericId);
                    }
                });
            })
            ->latest('completed_at');

        $attempts = $attemptsQuery->paginate(15)->withQueryString();

        $orders = SiapOrder::with(['user', 'assessment', 'redeemedByUser'])
            ->when($request->filled('order_search'), function ($q) use ($request) {
                $s = trim((string) $request->input('order_search'));
                $q->where(function ($sub) use ($s) {
                    $sub->where('redeem_code', 'like', "%{$s}%")
                        ->orWhere('participant_name', 'like', "%{$s}%")
                        ->orWhere('email', 'like', "%{$s}%");
                });
            })
            ->latest()
            ->paginate(15, ['*'], 'orders_page')
            ->withQueryString();

        $paidBundleOrders = SiapOrder::where('product_type', SiapOrder::PRODUCT_BUNDLE)
            ->where('status', SiapOrder::STATUS_PAID)
            ->get(['fulfillment_notes']);

        $pendingBundles = $paidBundleOrders->filter(function ($o) {
            $notes = $o->fulfillment_notes ?? [];

            return ($notes['merchandise'] ?? 'pending') !== 'done'
                || ($notes['mentoring'] ?? 'pending') !== 'done'
                || ($notes['career_mapping'] ?? 'pending') !== 'done'
                || ($notes['voucher'] ?? 'pending') !== 'done';
        })->count();

        $stats = [
            'total_attempts' => SiapAttempt::where('status', SiapAttempt::STATUS_COMPLETED)->count(),
            'unlocked_attempts' => SiapAttempt::where('status', SiapAttempt::STATUS_COMPLETED)->where('is_full_unlocked', true)->count(),
            'total_revenue' => (int) SiapOrder::where('status', SiapOrder::STATUS_PAID)->sum('final_price'),
            'unused_redeems' => SiapOrder::where('status', SiapOrder::STATUS_PAID)->whereNotNull('redeem_code')->where('redeem_status', SiapOrder::REDEEM_UNUSED)->count(),
            'used_redeems' => SiapOrder::where('status', SiapOrder::STATUS_PAID)->whereNotNull('redeem_code')->where('redeem_status', SiapOrder::REDEEM_USED)->count(),
            'pending_bundles' => $pendingBundles,
        ];

        return view('siap-v2.admin.b2c', compact(
            'assessments',
            'currentAssessment',
            'pricing',
            'promoCodes',
            'attempts',
            'orders',
            'stats'
        ));
    }

    /**
     * Update SIAP Assessment Configuration.
     */
    public function updateConfig(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'assessment_id' => 'required|exists:siap_assessments,id',
            'title' => 'required|string|max:255',
            'subtitle' => 'nullable|string|max:500',
            'description' => 'nullable|string',
            'time_limit_minutes' => 'nullable|integer|min:1|max:180',
            'normal_price' => 'required|integer|min:0',
            'unlock_price' => 'required|integer|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        $assessment = SiapAssessment::findOrFail($data['assessment_id']);
        $assessment->update([
            'title' => $data['title'],
            'subtitle' => $data['subtitle'] ?? null,
            'description' => $data['description'] ?? null,
            'time_limit_minutes' => $data['time_limit_minutes'] ?? $assessment->time_limit_minutes,
            'normal_price' => $data['normal_price'],
            'unlock_price' => $data['unlock_price'],
            'is_active' => $request->boolean('is_active', false),
        ]);

        return redirect()->route('admin.siap.index', ['assessment_id' => $assessment->id])
            ->with('success', "Konfigurasi {$assessment->title} berhasil diperbarui.");
    }

    /**
     * Update Super Finger & Paket Lengkap SIAP pricing.
     */
    public function updatePricing(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'siap_super_finger_normal_price' => 'required|integer|min:0',
            'siap_super_finger_price' => 'required|integer|min:0',
            'siap_bundle_price' => 'required|integer|min:0',
        ]);

        foreach ($data as $key => $value) {
            Option::updateOrCreate(
                ['category' => 'siap_pricing', 'key' => $key],
                ['label' => (string) $value, 'is_active' => true]
            );
        }

        return redirect()->route('admin.siap.index')
            ->with('success', 'Harga Super Finger & Paket Lengkap SIAP berhasil diperbarui.');
    }

    /**
     * Manage Questions for a SIAP Assessment.
     */
    public function questions(SiapAssessment $assessment): View
    {
        $assessment->load(['categories', 'questions.category']);

        return view('siap-v2.admin.questions', compact('assessment'));
    }

    public function storeQuestion(Request $request, SiapAssessment $assessment): RedirectResponse
    {
        $rules = ['question_text' => 'required|string|max:1000'];
        if ($assessment->isForcedChoice()) {
            $rules['option_a'] = 'required|string|max:500';
            $rules['option_b'] = 'required|string|max:500';
            $rules['option_c'] = 'required|string|max:500';
            $rules['option_d'] = 'required|string|max:500';
            $rules['option_e'] = 'required|string|max:500';
        } else {
            $rules['siap_category_id'] = 'required|exists:siap_categories,id';
        }

        $data = $request->validate($rules);

        $options = null;
        if ($assessment->isForcedChoice()) {
            $options = [
                ['key' => 'A', 'category_slug' => 'square', 'text' => $data['option_a']],
                ['key' => 'B', 'category_slug' => 'triangle', 'text' => $data['option_b']],
                ['key' => 'C', 'category_slug' => 'rectangle', 'text' => $data['option_c']],
                ['key' => 'D', 'category_slug' => 'circle', 'text' => $data['option_d']],
                ['key' => 'E', 'category_slug' => 'squiggle', 'text' => $data['option_e']],
            ];
        }

        $nextOrder = ($assessment->questions()->max('sort_order') ?? 0) + 1;

        SiapQuestion::create([
            'siap_assessment_id' => $assessment->id,
            'siap_category_id' => $data['siap_category_id'] ?? null,
            'question_text' => $data['question_text'],
            'options' => $options,
            'sort_order' => $nextOrder,
            'is_active' => true,
        ]);

        $assessment->update(['question_count' => $assessment->questions()->where('is_active', true)->count()]);

        return redirect()->route('admin.siap.questions', $assessment)
            ->with('success', 'Pertanyaan berhasil ditambahkan.');
    }

    public function updateQuestion(Request $request, SiapAssessment $assessment, SiapQuestion $question): RedirectResponse
    {
        if ($question->siap_assessment_id !== $assessment->id) {
            abort(404);
        }

        $rules = ['question_text' => 'required|string|max:1000'];
        if ($assessment->isForcedChoice()) {
            $rules['option_a'] = 'required|string|max:500';
            $rules['option_b'] = 'required|string|max:500';
            $rules['option_c'] = 'required|string|max:500';
            $rules['option_d'] = 'required|string|max:500';
            $rules['option_e'] = 'required|string|max:500';
        } else {
            $rules['siap_category_id'] = 'required|exists:siap_categories,id';
        }

        $data = $request->validate($rules);

        $options = $question->options;
        if ($assessment->isForcedChoice()) {
            $options = [
                ['key' => 'A', 'category_slug' => 'square', 'text' => $data['option_a']],
                ['key' => 'B', 'category_slug' => 'triangle', 'text' => $data['option_b']],
                ['key' => 'C', 'category_slug' => 'rectangle', 'text' => $data['option_c']],
                ['key' => 'D', 'category_slug' => 'circle', 'text' => $data['option_d']],
                ['key' => 'E', 'category_slug' => 'squiggle', 'text' => $data['option_e']],
            ];
        }

        $question->update([
            'siap_category_id' => $data['siap_category_id'] ?? null,
            'question_text' => $data['question_text'],
            'options' => $options,
        ]);

        return redirect()->route('admin.siap.questions', $assessment)
            ->with('success', 'Pertanyaan berhasil diperbarui.');
    }

    public function deleteQuestion(SiapAssessment $assessment, SiapQuestion $question): RedirectResponse
    {
        if ($question->siap_assessment_id !== $assessment->id) {
            abort(404);
        }

        $question->delete();
        $assessment->update(['question_count' => $assessment->questions()->where('is_active', true)->count()]);

        return redirect()->route('admin.siap.questions', $assessment)
            ->with('success', 'Pertanyaan berhasil dihapus.');
    }

    /**
     * Validate & Consume Super Finger Redeem Code (single-use).
     */
    public function redeemCode(Request $request): RedirectResponse
    {
        $request->validate(['redeem_code' => 'required|string|max:32']);

        $result = $this->siapService->redeemCode($request->input('redeem_code'), Auth::user());

        return redirect()->route('admin.siap.index', ['tab' => 'orders'])
            ->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Manually verify a pending SIAP order (e.g. if Xendit webhook callback was missed)
     * and trigger full fulfillment (unlock results, redeem code, certificate, email).
     */
    public function verifyOrder(SiapOrder $order): RedirectResponse
    {
        if ($order->isPaid()) {
            return redirect()->route('admin.siap.index', ['tab' => 'orders'])
                ->with('info', "Pesanan #ORDER-{$order->id} sudah berstatus terverifikasi (PAID).");
        }

        if ($order->payment_transaction_id) {
            $tx = PaymentTransaction::find($order->payment_transaction_id);
            if ($tx && ! $tx->isPaid()) {
                $tx->update([
                    'status' => 'PAID',
                    'paid_at' => $tx->paid_at ?? now(),
                ]);
            }
        }

        $this->siapService->fulfillPaidOrder($order);

        return redirect()->route('admin.siap.index', ['tab' => 'orders'])
            ->with('success', "Pembayaran untuk {$order->participant_name} (#ORDER-{$order->id}) berhasil diverifikasi secara manual.");
    }

    /**
     * Update Manual Fulfillment Checklist for Paket Lengkap SIAP.
     */
    public function updateFulfillment(Request $request, SiapOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'merchandise' => 'required|in:pending,done',
            'mentoring' => 'required|in:pending,done',
            'career_mapping' => 'required|in:pending,done',
            'voucher' => 'required|in:pending,done',
            'notes' => 'nullable|string|max:1000',
        ]);

        $order->update(['fulfillment_notes' => $data]);

        return redirect()->route('admin.siap.index', ['tab' => 'orders'])
            ->with('success', "Status fulfillment untuk {$order->participant_name} (#ORDER-{$order->id}) berhasil diperbarui.");
    }

    public function storePromo(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => 'required|string|max:50|unique:promo_codes,code',
            'name' => 'required|string|max:255',
            'type' => 'required|in:percentage,fixed_amount',
            'value' => 'required|integer|min:1',
            'max_uses' => 'nullable|integer|min:1',
        ]);

        $data['code'] = strtoupper(trim($data['code']));
        $data['is_active'] = true;
        $data['channel'] = PromoCode::CHANNEL_SIAP;
        $data['created_by'] = auth()->id();

        PromoCode::create($data);

        return redirect()->route('admin.siap.index', ['tab' => 'promos'])
            ->with('success', "Kode diskon {$data['code']} berhasil ditambahkan!");
    }

    public function togglePromo(PromoCode $promo): RedirectResponse
    {
        $promo->update(['is_active' => ! $promo->is_active]);

        return redirect()->route('admin.siap.index', ['tab' => 'promos'])
            ->with('success', "Status kode diskon {$promo->code} berhasil diperbarui.");
    }

    public function destroyPromo(PromoCode $promo): RedirectResponse
    {
        $code = $promo->code;
        $promo->delete();

        return redirect()->route('admin.siap.index', ['tab' => 'promos'])
            ->with('success', "Kode diskon {$code} berhasil dihapus.");
    }

    /**
     * Daftar kode voucher SIAP (harga final).
     */
    public function vouchers(): View
    {
        $vouchers = PromoCode::siap()
            ->where('type', PromoCode::TYPE_FINAL_PRICE)
            ->with('creator')
            ->latest()
            ->get();

        $stats = [
            'total' => $vouchers->count(),
            'active' => $vouchers->where('is_active', true)->count(),
            'used' => (int) $vouchers->sum('used_count'),
            'products' => $vouchers->pluck('product_type')->filter()->unique()->count(),
        ];

        return view('siap-v2.admin.vouchers', compact('vouchers', 'stats'));
    }

    /**
     * Simpan kode voucher SIAP baru (tipe harga final).
     */
    public function storeVoucher(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => 'required|string|max:50|unique:promo_codes,code',
            'name' => 'required|string|max:255',
            'product_type' => 'required|in:'.implode(',', [
                PromoCode::PRODUCT_ASSESSMENT_FULL,
                PromoCode::PRODUCT_SUPER_FINGER,
                PromoCode::PRODUCT_BUNDLE_SIAP,
            ]),
            'final_price' => 'required|integer|min:1',
            'max_uses' => 'nullable|integer|min:1',
            'starts_at' => 'nullable|date',
            'expires_at' => 'nullable|date|after_or_equal:starts_at',
            'description' => 'nullable|string|max:1000',
        ], [
            'product_type.required' => 'Produk wajib dipilih untuk kode voucher.',
            'final_price.required' => 'Harga final wajib diisi.',
        ]);

        $code = strtoupper(trim($data['code']));

        PromoCode::create([
            'code' => $code,
            'name' => $data['name'],
            'type' => PromoCode::TYPE_FINAL_PRICE,
            'value' => (int) $data['final_price'],
            'channel' => PromoCode::CHANNEL_SIAP,
            'product_type' => $data['product_type'],
            'max_uses' => $data['max_uses'] ?? null,
            'starts_at' => $data['starts_at'] ?? null,
            'expires_at' => $data['expires_at'] ?? null,
            'description' => $data['description'] ?? null,
            'is_active' => true,
            'created_by' => auth()->id(),
        ]);

        return redirect()->route('admin.siap.vouchers.index')
            ->with('success', "Kode voucher {$code} berhasil dibuat.");
    }

    /**
     * Aktifkan / nonaktifkan kode voucher SIAP.
     */
    public function toggleVoucher(PromoCode $promo): RedirectResponse
    {
        abort_unless($this->isSiapVoucher($promo), 404);

        $promo->update(['is_active' => ! $promo->is_active]);

        return redirect()->route('admin.siap.vouchers.index')
            ->with('success', "Status kode voucher {$promo->code} berhasil diperbarui.");
    }

    /**
     * Hapus kode voucher SIAP.
     */
    public function destroyVoucher(PromoCode $promo): RedirectResponse
    {
        abort_unless($this->isSiapVoucher($promo), 404);

        $code = $promo->code;
        $promo->delete();

        return redirect()->route('admin.siap.vouchers.index')
            ->with('success', "Kode voucher {$code} berhasil dihapus.");
    }

    /**
     * Apakah kode promo merupakan kode voucher SIAP (channel SIAP + tipe harga final).
     */
    private function isSiapVoucher(PromoCode $promo): bool
    {
        return $promo->channel === PromoCode::CHANNEL_SIAP
            && $promo->type === PromoCode::TYPE_FINAL_PRICE;
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $attempts = SiapAttempt::with(['user', 'assessment', 'partner', 'participant'])
            ->filterAdmin($request->query())
            ->orderByRaw('COALESCE(completed_at, updated_at) DESC')
            ->orderByDesc('id')
            ->get();

        $filename = 'hasil-asesmen-siap-'.date('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($attempts) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");

            fputcsv($output, [
                'No',
                'ID Attempt',
                'User ID',
                'Nama Peserta',
                'Email Google',
                'TTL',
                'Alamat',
                'No. WhatsApp',
                'Sumber / Mitra',
                'Jenis Asesmen',
                'Profil Dominan',
                'Skor Tertinggi (%)',
                'Status Akses',
                'Tanggal Selesai',
            ]);

            foreach ($attempts as $idx => $attempt) {
                $topPct = $attempt->scores[0]['percentage'] ?? 0;
                fputcsv($output, [
                    $idx + 1,
                    'SIAP-'.$attempt->id,
                    $attempt->user_id,
                    $attempt->display_participant_name,
                    $attempt->display_email,
                    $attempt->formatted_ttl,
                    $attempt->address ?? '-',
                    $attempt->display_phone,
                    $attempt->partner?->organization_name ?? 'B2C Individu',
                    $attempt->assessment?->title ?? '-',
                    $attempt->dominant_label,
                    $topPct.'%',
                    $attempt->is_full_unlocked ? 'FULL AKSES (LUNAS)' : 'PREVIEW',
                    $attempt->completed_at?->format('d/m/Y H:i') ?? '-',
                ]);
            }

            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportPdf(Request $request): View
    {
        $attempts = SiapAttempt::with(['user', 'assessment', 'partner', 'participant'])
            ->filterAdmin($request->query())
            ->orderByRaw('COALESCE(completed_at, updated_at) DESC')
            ->orderByDesc('id')
            ->get();

        return view('exports.siap-results-pdf', compact('attempts'));
    }
}
