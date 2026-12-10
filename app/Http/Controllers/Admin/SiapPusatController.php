<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Siap\GrantSiapMouRequest;
use App\Http\Requests\Siap\StoreSiapChildPartnerRequest;
use App\Models\SiapAssessment;
use App\Models\SiapAttempt;
use App\Models\SiapPackage;
use App\Models\SiapPartner;
use App\Models\SiapTokenTransaction;
use App\Services\Siap\SiapEntitlementService;
use App\Services\Siap\SiapPartnerTreeService;
use App\Services\Siap\SiapWalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SiapPusatController extends Controller
{
    public function __construct(
        private SiapPartnerTreeService $treeService,
        private SiapWalletService $walletService,
        private SiapEntitlementService $entitlementService
    ) {}

    public function dashboard(): View
    {
        $stats = $this->treeService->getOverviewStats(null);

        $revenueIdr = (int) SiapTokenTransaction::where('type', SiapTokenTransaction::TYPE_PURCHASE)
            ->sum('total_price_idr');

        $pendingPartners = SiapPartner::with('parent')
            ->latest('id')
            ->limit(6)
            ->get();

        $topPartners = SiapPartner::with(['wallet', 'parent'])
            ->withCount(['participants', 'children'])
            ->orderBy('depth')
            ->orderBy('organization_name')
            ->limit(8)
            ->get();

        return view('siap-v2.admin.dashboard', compact('stats', 'revenueIdr', 'pendingPartners', 'topPartners'));
    }

    public function network(Request $request): View
    {
        $selectedPartner = null;
        if ($request->filled('partner')) {
            $selectedPartner = SiapPartner::with(['wallet', 'parent', 'children.wallet', 'participants', 'subscriptions.package'])
                ->find((int) $request->query('partner'));
        }

        $partners = SiapPartner::with(['wallet', 'parent', 'subscriptions.package'])
            ->withCount(['participants', 'children'])
            ->orderBy('path')
            ->get();

        $distributors = $partners->where('type', SiapPartner::TYPE_DISTRIBUTOR)->values();
        $packages = SiapPackage::where('billing_type', SiapPackage::BILLING_UNLIMITED_ANNUAL)
            ->where('is_active', true)
            ->get();

        return view('siap-v2.admin.network', compact('partners', 'distributors', 'selectedPartner', 'packages'));
    }

    public function storePartner(StoreSiapChildPartnerRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $parent = ! empty($validated['parent_id'])
            ? SiapPartner::findOrFail((int) $validated['parent_id'])
            : null;

        $partner = $this->treeService->createPartner($validated, $parent, $request->user());

        return redirect()->route('admin.siap.pusat.network', ['partner' => $partner->id])
            ->with('siap_toast', "{$partner->organization_name} berhasil ditambahkan ke jaringan SIAP.");
    }

    public function togglePartnerStatus(SiapPartner $partner): RedirectResponse
    {
        $next = $partner->verification_status === SiapPartner::STATUS_VERIFIED
            ? SiapPartner::STATUS_SUSPENDED
            : SiapPartner::STATUS_VERIFIED;

        $partner->update(['verification_status' => $next]);

        return back()->with('siap_toast', "Status {$partner->organization_name} diperbarui menjadi {$next}.");
    }

    public function grantMou(GrantSiapMouRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $partner = SiapPartner::findOrFail((int) $validated['siap_partner_id']);

        if ($validated['grant_type'] === 'tokens') {
            $amount = max(1, (int) ($validated['token_amount'] ?? 0));
            $this->walletService->creditTokens(
                $partner,
                $amount,
                SiapTokenTransaction::TYPE_ADMIN_GRANT,
                [
                    'created_by' => $request->user()?->id,
                    'notes' => $validated['notes'] ?: "Alokasi MOU {$amount} token oleh Pusat",
                ]
            );

            return back()->with('siap_toast', "{$amount} token berhasil dikreditkan ke {$partner->organization_name}.");
        }

        $package = SiapPackage::findOrFail((int) $validated['siap_package_id']);
        $this->entitlementService->activateSubscription(
            $partner,
            $package,
            null,
            $request->user(),
            $validated['notes'] ?: "Aktivasi manual MOU {$package->name}"
        );

        return back()->with('siap_toast', "Paket {$package->name} diaktifkan untuk {$partner->organization_name}.");
    }

    public function packages(): View
    {
        $packages = SiapPackage::orderBy('billing_type')->orderBy('price_idr')->get();

        return view('siap-v2.admin.packages', compact('packages'));
    }

    public function storePackage(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'billing_type' => ['required', 'in:token_pack,unlimited_annual'],
            'target_partner_type' => ['required', 'in:any,distributor,teacher'],
            'token_amount' => ['nullable', 'integer', 'min:1'],
            'min_quantity' => ['required', 'integer', 'min:1'],
            'duration_days' => ['nullable', 'integer', 'min:1'],
            'price_idr' => ['required', 'integer', 'min:1000'],
            'scope' => ['required', 'in:self_only,include_children'],
        ]);

        SiapPackage::create([
            ...$validated,
            'slug' => Str::slug($validated['name']).'-'.Str::lower(Str::random(4)),
            'is_active' => true,
        ]);

        return back()->with('siap_toast', 'Paket baru berhasil ditambahkan.');
    }

    public function togglePackage(SiapPackage $package): RedirectResponse
    {
        $package->update(['is_active' => ! $package->is_active]);

        return back()->with('siap_toast', 'Status paket diperbarui.');
    }

    public function catalog(): View
    {
        $assessments = SiapAssessment::orderBy('sort_order')->get();

        return view('siap-v2.admin.catalog', compact('assessments'));
    }

    public function storeAssessment(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category_name' => ['required', 'string', 'max:100'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'scoring_type' => ['required', 'in:forced_choice,likert'],
            'question_count' => ['required', 'integer', 'min:1', 'max:300'],
            'time_limit_minutes' => ['required', 'integer', 'min:1', 'max:240'],
            'token_cost' => ['required', 'integer', 'min:1', 'max:100'],
            'license_status' => ['required', 'in:validated,in_development,licensed_only'],
            'target_audience' => ['nullable', 'string', 'max:150'],
        ]);

        SiapAssessment::create([
            ...$validated,
            'slug' => Str::slug($validated['title']).'-'.Str::lower(Str::random(4)),
            'badge' => strtoupper($validated['category_name']),
            'is_active' => true,
            'sort_order' => (SiapAssessment::max('sort_order') ?? 0) + 1,
        ]);

        return back()->with('siap_toast', 'Instrumen asesmen baru ditambahkan ke Assessment Library.');
    }

    public function updateAssessmentMeta(Request $request, SiapAssessment $assessment): RedirectResponse
    {
        $validated = $request->validate([
            'category_name' => ['required', 'string', 'max:100'],
            'token_cost' => ['required', 'integer', 'min:1', 'max:100'],
            'license_status' => ['required', 'in:validated,in_development,licensed_only'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $assessment->update([
            'category_name' => $validated['category_name'],
            'token_cost' => $validated['token_cost'],
            'license_status' => $validated['license_status'],
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('siap_toast', "Pengaturan {$assessment->title} diperbarui.");
    }

    public function transactions(): View
    {
        $transactions = SiapTokenTransaction::with(['partner', 'counterparty', 'creator'])
            ->latest('id')
            ->limit(100)
            ->get();

        $attempts = SiapAttempt::with(['assessment', 'partner', 'participant'])
            ->whereNotNull('siap_partner_id')
            ->latest('id')
            ->limit(50)
            ->get();

        return view('siap-v2.admin.transactions', compact('transactions', 'attempts'));
    }
}
