<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SiapParticipant extends Model
{
    public const STATUS_INVITED = 'invited';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'siap_partner_id',
        'code',
        'full_name',
        'email',
        'phone',
        'birth_date',
        'gender',
        'blood_type',
        'notes',
        'activation_code',
        'activation_code_sent_at',
        'activation_code_expires_at',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'activation_code_sent_at' => 'datetime',
            'activation_code_expires_at' => 'datetime',
        ];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(SiapPartner::class, 'siap_partner_id');
    }

    public function sessionParticipants(): HasMany
    {
        return $this->hasMany(SiapSessionParticipant::class)->latest('id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(SiapAttempt::class, 'siap_participant_id')->latest('id');
    }

    public function isExpired(): bool
    {
        if ($this->status === self::STATUS_EXPIRED) {
            return true;
        }

        return $this->activation_code_expires_at !== null && $this->activation_code_expires_at->isPast();
    }
}
