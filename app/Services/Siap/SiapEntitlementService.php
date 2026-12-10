<?php

namespace App\Services\Siap;

use App\Models\PaymentTransaction;
use App\Models\SiapAssessment;
use App\Models\SiapPackage;
use App\Models\SiapPartner;
use App\Models\SiapPartnerSubscription;
use App\Models\SiapTokenTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SiapEntitlementService
{
    public function __construct(private SiapWalletService $walletService) {}

    /**
     * @return array{source: string, subscription: SiapPartnerSubscription}|null
     */
    public function resolveActiveSubscription(SiapPartner $partner, ?SiapAssessment $assessment = null): ?array
    {
        $ownSubs = SiapPartnerSubscription::with('package')
            ->where('siap_partner_id', $partner->id)
            ->activeNow()
            ->latest('expires_at')
            ->get();

        foreach ($ownSubs as $sub) {
            if (! $assessment || ($sub->package && $sub->package->includesAssessment($assessment->id))) {
                return ['source' => 'subscription', 'subscription' => $sub];
            }
        }

        $ancestorIds = $partner->ancestorIds();
        if (! empty($ancestorIds)) {
            $parentSubs = SiapPartnerSubscription::with('package')
                ->whereIn('siap_partner_id', $ancestorIds)
                ->where('scope', SiapPackage::SCOPE_INCLUDE_CHILDREN)
                ->activeNow()
                ->latest('expires_at')
                ->get();

            foreach ($parentSubs as $sub) {
                if (! $assessment || ($sub->package && $sub->package->includesAssessment($assessment->id))) {
                    return ['source' => 'parent_subscription', 'subscription' => $sub];
                }
            }
        }

        return null;
    }

    /**
     * Authorize an assessment seat via 1-year unlimited package or atomic token deduction.
     *
     * @return array{source: string, token_transaction: ?SiapTokenTransaction, subscription: ?SiapPartnerSubscription}
     */
    public function authorizeAndConsume(
        SiapPartner $partner,
        SiapAssessment $assessment,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?User $actor = null,
        ?string $notes = null
    ): array {
        $activeSub = $this->resolveActiveSubscription($partner, $assessment);
        if ($activeSub !== null) {
            return [
                'source' => $activeSub['source'],
                'token_transaction' => null,
                'subscription' => $activeSub['subscription'],
            ];
        }

        $cost = max(1, (int) ($assessment->token_cost ?: 1));
        $tx = $this->walletService->debitTokens(
            $partner,
            $cost,
            SiapTokenTransaction::TYPE_CONSUME,
            [
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'created_by' => $actor?->id,
                'notes' => $notes ?: "Aktivasi asesmen {$assessment->title}",
            ]
        );

        return [
            'source' => 'token',
            'token_transaction' => $tx,
            'subscription' => null,
        ];
    }

    public function activateSubscription(
        SiapPartner $partner,
        SiapPackage $package,
        ?PaymentTransaction $paymentTransaction = null,
        ?User $grantedBy = null,
        ?string $notes = null
    ): SiapPartnerSubscription {
        if ($paymentTransaction) {
            $existing = SiapPartnerSubscription::where('payment_transaction_id', $paymentTransaction->id)->first();
            if ($existing) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($partner, $package, $paymentTransaction, $grantedBy, $notes): SiapPartnerSubscription {
            $days = max(1, (int) ($package->duration_days ?: 365));
            $startsAt = now();

            $latestActive = SiapPartnerSubscription::where('siap_partner_id', $partner->id)
                ->where('siap_package_id', $package->id)
                ->activeNow()
                ->latest('expires_at')
                ->first();

            if ($latestActive && $latestActive->expires_at->isFuture()) {
                $startsAt = $latestActive->expires_at;
            }

            return SiapPartnerSubscription::create([
                'siap_partner_id' => $partner->id,
                'siap_package_id' => $package->id,
                'payment_transaction_id' => $paymentTransaction?->id,
                'granted_by_user_id' => $grantedBy?->id,
                'status' => SiapPartnerSubscription::STATUS_ACTIVE,
                'scope' => $package->scope ?: SiapPackage::SCOPE_SELF_ONLY,
                'starts_at' => now(),
                'expires_at' => $startsAt->copy()->addDays($days),
                'notes' => $notes,
            ]);
        });
    }
}
