<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SiapSimulationAccount extends Model
{
    use HasFactory;

    public const TARGET_DASHBOARD = 'dashboard';

    public const TARGET_SIAP = 'siap';

    protected $fillable = [
        'user_id',
        'created_by',
        'label',
        'login_token',
        'redirect_target',
        'bypass_payment',
        'scan_count',
        'last_scanned_at',
    ];

    protected function casts(): array
    {
        return [
            'bypass_payment' => 'boolean',
            'scan_count' => 'integer',
            'last_scanned_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function qrLoginUrl(): string
    {
        if ($this->redirect_target === self::TARGET_DASHBOARD) {
            return route('qr-login', ['token' => $this->login_token]);
        }

        return route('siap.qr-login', ['token' => $this->login_token]);
    }
}
