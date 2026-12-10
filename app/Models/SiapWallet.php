<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SiapWallet extends Model
{
    protected $fillable = [
        'siap_partner_id',
        'available_tokens',
        'reserved_tokens',
        'lifetime_purchased_tokens',
        'lifetime_consumed_tokens',
    ];

    protected function casts(): array
    {
        return [
            'available_tokens' => 'integer',
            'reserved_tokens' => 'integer',
            'lifetime_purchased_tokens' => 'integer',
            'lifetime_consumed_tokens' => 'integer',
        ];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(SiapPartner::class, 'siap_partner_id');
    }
}
