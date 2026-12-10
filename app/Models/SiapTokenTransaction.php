<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SiapTokenTransaction extends Model
{
    public $timestamps = false;

    public const TYPE_PURCHASE = 'purchase';

    public const TYPE_TRANSFER_OUT = 'transfer_out';

    public const TYPE_TRANSFER_IN = 'transfer_in';

    public const TYPE_RESERVE = 'reserve';

    public const TYPE_CONSUME = 'consume';

    public const TYPE_RELEASE = 'release';

    public const TYPE_ADMIN_GRANT = 'admin_grant';

    public const TYPE_REFUND = 'refund';

    protected $fillable = [
        'siap_partner_id',
        'counterparty_partner_id',
        'type',
        'amount',
        'balance_after',
        'unit_price_idr',
        'total_price_idr',
        'reference_type',
        'reference_id',
        'payment_transaction_id',
        'created_by',
        'notes',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'balance_after' => 'integer',
            'unit_price_idr' => 'integer',
            'total_price_idr' => 'integer',
            'reference_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(SiapPartner::class, 'siap_partner_id');
    }

    public function counterparty(): BelongsTo
    {
        return $this->belongsTo(SiapPartner::class, 'counterparty_partner_id');
    }

    public function paymentTransaction(): BelongsTo
    {
        return $this->belongsTo(PaymentTransaction::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
