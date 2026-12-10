<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SiapPartnerSubscription extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'siap_partner_id',
        'siap_package_id',
        'payment_transaction_id',
        'granted_by_user_id',
        'status',
        'scope',
        'starts_at',
        'expires_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(SiapPartner::class, 'siap_partner_id');
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(SiapPackage::class, 'siap_package_id');
    }

    public function paymentTransaction(): BelongsTo
    {
        return $this->belongsTo(PaymentTransaction::class);
    }

    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by_user_id');
    }

    public function isCurrentlyActive(): bool
    {
        $now = now();

        return $this->status === self::STATUS_ACTIVE
            && $this->starts_at !== null
            && $this->expires_at !== null
            && $this->starts_at->lte($now)
            && $this->expires_at->gte($now);
    }

    public function scopeActiveNow(Builder $query): Builder
    {
        $now = now();

        return $query->where('status', self::STATUS_ACTIVE)
            ->where('starts_at', '<=', $now)
            ->where('expires_at', '>=', $now);
    }
}
