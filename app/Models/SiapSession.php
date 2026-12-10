<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SiapSession extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_COMPLETED = 'completed';

    protected $fillable = [
        'siap_partner_id',
        'siap_assessment_id',
        'session_code',
        'title',
        'purpose',
        'description',
        'starts_at',
        'ends_at',
        'time_limit_minutes',
        'max_attempts',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'time_limit_minutes' => 'integer',
            'max_attempts' => 'integer',
        ];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(SiapPartner::class, 'siap_partner_id');
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(SiapAssessment::class, 'siap_assessment_id');
    }

    public function sessionParticipants(): HasMany
    {
        return $this->hasMany(SiapSessionParticipant::class)->latest('id');
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(SiapParticipant::class, 'siap_session_participants')
            ->withPivot(['status', 'entitlement_source', 'is_result_shared', 'siap_attempt_id'])
            ->withTimestamps();
    }
}
