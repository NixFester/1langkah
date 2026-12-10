<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SiapPartner extends Model
{
    public const TYPE_DISTRIBUTOR = 'distributor';

    public const TYPE_TEACHER = 'teacher';

    public const STATUS_PENDING = 'pending';

    public const STATUS_VERIFIED = 'verified';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = [
        'user_id',
        'parent_id',
        'path',
        'depth',
        'type',
        'code',
        'organization_name',
        'organization_type',
        'pic_name',
        'phone',
        'city',
        'address',
        'verification_status',
        'can_view_child_results',
        'mou_expires_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'depth' => 'integer',
            'can_view_child_results' => 'boolean',
            'mou_expires_at' => 'date',
            'metadata' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('organization_name');
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(SiapWallet::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(SiapPartnerSubscription::class)->latest('expires_at');
    }

    public function tokenTransactions(): HasMany
    {
        return $this->hasMany(SiapTokenTransaction::class)->latest('id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(SiapParticipant::class)->latest('id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(SiapSession::class)->latest('id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(SiapAttempt::class, 'siap_partner_id')->latest('id');
    }

    public function isDistributor(): bool
    {
        return $this->type === self::TYPE_DISTRIBUTOR;
    }

    public function isTeacher(): bool
    {
        return $this->type === self::TYPE_TEACHER;
    }

    public function isVerified(): bool
    {
        return $this->verification_status === self::STATUS_VERIFIED;
    }

    /**
     * @return array<int, int>
     */
    public function ancestorIds(): array
    {
        $parts = array_filter(explode('/', trim((string) $this->path, '/')));
        $ids = array_map('intval', $parts);

        return array_values(array_filter($ids, fn (int $id): bool => $id > 0 && $id !== (int) $this->id));
    }

    public function scopeDescendantsOf(Builder $query, self $root, bool $includeSelf = true): Builder
    {
        $query->where('path', 'like', $root->path.'%');
        if (! $includeSelf) {
            $query->where('id', '!=', $root->id);
        }

        return $query;
    }
}
