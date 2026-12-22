<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class SiapAttempt extends Model
{
    use HasFactory;

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    protected $fillable = [
        'user_id',
        'guest_token',
        'siap_assessment_id',
        'siap_partner_id',
        'siap_participant_id',
        'siap_session_id',
        'status',
        'participant_name',
        'google_email',
        'birth_place',
        'birth_date',
        'address',
        'whatsapp',
        'answers',
        'scores',
        'dominant_profile',
        'is_full_unlocked',
        'is_shared_with_participant',
        'shared_at',
        'unlocked_at',
        'payment_amount',
        'time_spent_seconds',
        'auto_submitted',
        'email_sent_at',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'answers' => 'array',
            'scores' => 'array',
            'dominant_profile' => 'array',
            'is_full_unlocked' => 'boolean',
            'is_shared_with_participant' => 'boolean',
            'shared_at' => 'datetime',
            'unlocked_at' => 'datetime',
            'payment_amount' => 'integer',
            'time_spent_seconds' => 'integer',
            'auto_submitted' => 'boolean',
            'email_sent_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(SiapAssessment::class, 'siap_assessment_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(SiapPartner::class, 'siap_partner_id');
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(SiapParticipant::class, 'siap_participant_id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(SiapSession::class, 'siap_session_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(SiapOrder::class, 'siap_attempt_id');
    }

    public function certificate(): MorphOne
    {
        return $this->morphOne(Certificate::class, 'certifiable');
    }

    public function getFormattedTtlAttribute(): string
    {
        $parts = [];
        if ($this->birth_place) {
            $parts[] = $this->birth_place;
        }
        if ($this->birth_date) {
            $parts[] = $this->birth_date->format('d/m/Y');
        }

        return $parts ? implode(', ', $parts) : '-';
    }

    public function getDisplayParticipantNameAttribute(): string
    {
        return $this->participant?->full_name
            ?? $this->participant_name
            ?? $this->user?->name
            ?? 'Peserta';
    }

    public function getDisplayEmailAttribute(): string
    {
        return $this->google_email
            ?? $this->participant?->email
            ?? $this->user?->email
            ?? '-';
    }

    public function getDisplayPhoneAttribute(): string
    {
        return $this->whatsapp
            ?? $this->participant?->phone
            ?? $this->user?->phone
            ?? '-';
    }

    public function getDominantLabelAttribute(): string
    {
        return (string) ($this->dominant_profile['label']
            ?? $this->dominant_profile['primary_label']
            ?? '-');
    }

    /**
     * Filter attempts for Admin SIAP listing and exports.
     *
     * @param  array<string, mixed>  $filters
     */
    public function scopeFilterAdmin(Builder $query, array $filters): Builder
    {
        $status = (string) ($filters['status'] ?? '');
        if ($status === '' || $status === self::STATUS_COMPLETED) {
            $query->where('status', self::STATUS_COMPLETED);
        } elseif ($status === self::STATUS_IN_PROGRESS) {
            $query->where('status', self::STATUS_IN_PROGRESS);
        }

        $assessmentId = $filters['assessment_id'] ?? $filters['assessment_filter'] ?? null;
        if ($assessmentId !== null && $assessmentId !== '' && is_numeric($assessmentId)) {
            $query->where('siap_assessment_id', (int) $assessmentId);
        }

        $source = (string) ($filters['source'] ?? '');
        if ($source === 'b2c') {
            $query->whereNull('siap_partner_id');
        } elseif ($source === 'b2b') {
            $query->whereNotNull('siap_partner_id');
        }

        $partnerId = $filters['partner_id'] ?? null;
        if ($partnerId !== null && $partnerId !== '' && is_numeric($partnerId)) {
            $query->where('siap_partner_id', (int) $partnerId);
        }

        $access = (string) ($filters['access'] ?? $filters['payment_status'] ?? '');
        if ($access === 'paid') {
            $query->where('is_full_unlocked', true);
        } elseif ($access === 'preview') {
            $query->where('is_full_unlocked', false);
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $numericId = preg_replace('/^SIAP-/i', '', $search);

            $matchingUserIds = User::query()
                ->where(function (Builder $q) use ($search): void {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                })
                ->pluck('id');

            $matchingParticipantIds = SiapParticipant::query()
                ->where(function (Builder $q) use ($search): void {
                    $q->where('full_name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                })
                ->pluck('id');

            $query->where(function (Builder $sub) use ($search, $numericId, $matchingUserIds, $matchingParticipantIds): void {
                $sub->where('participant_name', 'like', "%{$search}%")
                    ->orWhere('google_email', 'like', "%{$search}%")
                    ->orWhere('whatsapp', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%");

                if ($matchingUserIds->isNotEmpty()) {
                    $sub->orWhereIn('user_id', $matchingUserIds);
                }

                if ($matchingParticipantIds->isNotEmpty()) {
                    $sub->orWhereIn('siap_participant_id', $matchingParticipantIds);
                }

                if (is_numeric($numericId)) {
                    $sub->orWhere('id', (int) $numericId)
                        ->orWhere('user_id', (int) $numericId);
                }
            });
        }

        return $query;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED && $this->completed_at !== null;
    }
}
