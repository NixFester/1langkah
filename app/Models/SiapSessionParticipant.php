<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SiapSessionParticipant extends Model
{
    public const STATUS_NOT_STARTED = 'not_started';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'siap_session_id',
        'siap_participant_id',
        'entitlement_source',
        'token_transaction_id',
        'siap_attempt_id',
        'status',
        'is_result_shared',
        'shared_at',
        'access_ip',
        'access_location',
    ];

    protected function casts(): array
    {
        return [
            'is_result_shared' => 'boolean',
            'shared_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(SiapSession::class, 'siap_session_id');
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(SiapParticipant::class, 'siap_participant_id');
    }

    public function tokenTransaction(): BelongsTo
    {
        return $this->belongsTo(SiapTokenTransaction::class);
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(SiapAttempt::class, 'siap_attempt_id');
    }
}
