<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Model batch bulk (per sekolah) untuk SIAP.
 *
 * Satu batch = satu sekolah, berisi daftar peserta pada tabel
 * `siap_bulk_batch_items`. Kode peserta dibuat hanya setelah admin
 * mengonfirmasi pembayaran (status `paid`).
 *
 * @property int $id
 * @property string $school_name
 * @property int $price_per_seat_idr
 * @property int $total_amount
 * @property int $quantity
 * @property string $status
 */
class SiapBulkBatch extends Model
{
    use HasFactory;

    public const STATUS_PENDING_PAYMENT = 'pending_payment';

    public const STATUS_PAID = 'paid';

    public const STATUS_DELIVERED = 'delivered';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'school_name',
        'contact_name',
        'contact_phone',
        'price_per_seat_idr',
        'total_amount',
        'quantity',
        'status',
        'notes',
        'created_by',
        'paid_at',
        'paid_by',
        'codes_generated_at',
        'csv_downloaded_at',
    ];

    /**
     * Default atribut model (selaras dengan default kolom di migration).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => self::STATUS_PENDING_PAYMENT,
        'price_per_seat_idr' => 150000,
        'total_amount' => 0,
        'quantity' => 0,
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'price_per_seat_idr' => 'integer',
        'total_amount' => 'integer',
        'quantity' => 'integer',
        'paid_at' => 'datetime',
        'codes_generated_at' => 'datetime',
        'csv_downloaded_at' => 'datetime',
    ];

    /**
     * Relasi ke item peserta dalam batch ini.
     */
    public function items(): HasMany
    {
        return $this->hasMany(SiapBulkBatchItem::class)->orderBy('sort_order');
    }

    /**
     * Relasi ke admin SIAP yang membuat batch.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Relasi ke admin SIAP yang mengonfirmasi pembayaran.
     */
    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    /**
     * Scope: batch dengan status tertentu.
     */
    public function scopeStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope: batch yang belum dibayar.
     */
    public function scopePendingPayment($query)
    {
        return $query->where('status', self::STATUS_PENDING_PAYMENT);
    }

    /**
     * Scope: batch yang sudah lunas (kode sudah boleh dibuat/diunduh).
     */
    public function scopePaid($query)
    {
        return $query->whereIn('status', [self::STATUS_PAID, self::STATUS_DELIVERED]);
    }

    /**
     * Total tagihan batch (alias dari total_amount).
     */
    public function getTotalAttribute(): int
    {
        return (int) $this->total_amount;
    }

    /**
     * Hitung ulang total tagihan & jumlah peserta dari item yang tersimpan.
     */
    public function recalculateTotals(): void
    {
        $quantity = $this->items()->count();

        $this->forceFill([
            'quantity' => $quantity,
            'total_amount' => $quantity * (int) $this->price_per_seat_idr,
        ])->save();
    }

    /**
     * Apakah batch sudah lunas (kode sudah dibuat).
     */
    public function isPaid(): bool
    {
        return in_array($this->status, [self::STATUS_PAID, self::STATUS_DELIVERED], true);
    }

    /**
     * Apakah batch masih bisa diedit (hanya sebelum pembayaran).
     */
    public function isEditable(): bool
    {
        return $this->status === self::STATUS_PENDING_PAYMENT;
    }
}
