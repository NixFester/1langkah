<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model item peserta dalam satu batch bulk SIAP.
 *
 * Satu baris = satu peserta sekolah. `code` dibuat saat admin mengonfirmasi
 * pembayaran dan hanya dapat dipakai satu kali.
 *
 * @property int $id
 * @property int $siap_bulk_batch_id
 * @property string $participant_name
 * @property string|null $code
 * @property string $status
 */
class SiapBulkBatchItem extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ISSUED = 'issued';

    public const STATUS_USED = 'used';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'siap_bulk_batch_id',
        'participant_name',
        'siap_assessment_id',
        'code',
        'status',
        'used_at',
        'used_by_user_id',
        'siap_order_id',
        'sort_order',
    ];

    /**
     * Default atribut model (selaras dengan default kolom di migration).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => self::STATUS_PENDING,
        'sort_order' => 0,
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'used_at' => 'datetime',
        'sort_order' => 'integer',
    ];

    /**
     * Relasi ke batch induk.
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(SiapBulkBatch::class, 'siap_bulk_batch_id');
    }

    /**
     * Relasi ke asesmen yang dikerjakan peserta.
     */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(SiapAssessment::class, 'siap_assessment_id');
    }

    /**
     * Relasi ke pengguna yang menukar kode.
     */
    public function usedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'used_by_user_id');
    }

    /**
     * Relasi ke order SIAP yang dibuat saat kode ditukar.
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(SiapOrder::class, 'siap_order_id');
    }

    /**
     * Scope: item yang kode-nya sudah dibuat.
     */
    public function scopeIssued($query)
    {
        return $query->where('status', self::STATUS_ISSUED);
    }

    /**
     * Tandai kode sudah dipakai oleh peserta.
     */
    public function markUsed(User $user): void
    {
        $this->forceFill([
            'status' => self::STATUS_USED,
            'used_at' => now(),
            'used_by_user_id' => $user->id,
        ])->save();
    }

    /**
     * Apakah kode item ini masih bisa dipakai peserta.
     */
    public function isUsable(): bool
    {
        return $this->status === self::STATUS_ISSUED
            && $this->code !== null
            && $this->code !== ''
            && $this->used_at === null;
    }

    /**
     * Normalisasi nama peserta untuk pencocokan kode bulk.
     *
     * Mengubah ke huruf kecil, menghapus gelar umum Indonesia (awalan/akhiran),
     * membersihkan tanda baca, dan merapikan spasi ganda.
     */
    public static function normalizeParticipantName(string $name): string
    {
        $normalized = mb_strtolower(trim($name), 'UTF-8');

        $prefixPattern = '/^(?:prof|drg|drh|drs|dra|dr|ir|kh|hj|h|ustadzah|ustadz|ust|bpk|bapak|ibu|sdri|sdr|tn|ny|nn)\.?\s+/u';
        do {
            $previous = $normalized;
            $normalized = (string) preg_replace($prefixPattern, '', $normalized);
            $normalized = ltrim($normalized);
        } while ($normalized !== $previous);

        $suffixPattern = '/(?:,|\s)+(?:s\.?\s*tr\.?\s*[a-z]+|s\.?\s*pd\.?\s*i|m\.?\s*pd\.?\s*i|s\.?\s*pd|s\.?\s*kom|s\.?\s*si|s\.?\s*psi|s\.?\s*sos|s\.?\s*ag|s\.?\s*ip|s\.?\s*sn|s\.?\s*ked|s\.?\s*kep|s\.?\s*farm|s\.?\s*gz|s\.?\s*e|s\.?\s*h|s\.?\s*t|m\.?\s*pd|m\.?\s*kom|m\.?\s*si|m\.?\s*kes|m\.?\s*ag|m\.?\s*psi|m\.?\s*sc|m\.?\s*m|m\.?\s*t|m\.?\s*h|a\.?\s*md|ph\.?\s*d|ns|apt|gr)\.?\s*$/u';
        do {
            $previous = $normalized;
            $normalized = (string) preg_replace($suffixPattern, '', $normalized);
            $normalized = rtrim($normalized, " \t\n\r\0\x0B,.");
        } while ($normalized !== $previous);

        $normalized = (string) preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $normalized);
        $normalized = (string) preg_replace('/\s+/u', ' ', $normalized);

        return trim($normalized);
    }

    /**
     * Apakah nama item ini cocok dengan salah satu kandidat nama peserta.
     */
    public function matchesParticipantName(?string ...$candidateNames): bool
    {
        $expected = self::normalizeParticipantName($this->participant_name);
        if ($expected === '') {
            return false;
        }

        foreach ($candidateNames as $candidate) {
            if ($candidate === null || trim($candidate) === '') {
                continue;
            }

            if (self::normalizeParticipantName($candidate) === $expected) {
                return true;
            }
        }

        return false;
    }
}
