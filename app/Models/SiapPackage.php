<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SiapPackage extends Model
{
    public const BILLING_TOKEN_PACK = 'token_pack';

    public const BILLING_UNLIMITED_ANNUAL = 'unlimited_annual';

    public const SCOPE_SELF_ONLY = 'self_only';

    public const SCOPE_INCLUDE_CHILDREN = 'include_children';

    protected $fillable = [
        'slug',
        'name',
        'description',
        'billing_type',
        'target_partner_type',
        'token_amount',
        'min_quantity',
        'duration_days',
        'price_idr',
        'scope',
        'included_assessment_ids',
        'max_participants_cap',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'token_amount' => 'integer',
            'min_quantity' => 'integer',
            'duration_days' => 'integer',
            'price_idr' => 'integer',
            'included_assessment_ids' => 'array',
            'max_participants_cap' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(SiapPartnerSubscription::class);
    }

    public function isUnlimitedAnnual(): bool
    {
        return $this->billing_type === self::BILLING_UNLIMITED_ANNUAL;
    }

    public function isTokenPack(): bool
    {
        return $this->billing_type === self::BILLING_TOKEN_PACK;
    }

    public function includesAssessment(int $assessmentId): bool
    {
        if (empty($this->included_assessment_ids)) {
            return true;
        }

        return in_array($assessmentId, array_map('intval', $this->included_assessment_ids), true);
    }
}
