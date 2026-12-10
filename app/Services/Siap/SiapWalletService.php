<?php

namespace App\Services\Siap;

use App\Exceptions\InsufficientEntitlementException;
use App\Models\SiapPartner;
use App\Models\SiapTokenTransaction;
use App\Models\SiapWallet;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SiapWalletService
{
    public function __construct(private SiapPartnerTreeService $treeService) {}

    /**
     * @param  array<string, mixed>  $meta
     */
    public function creditTokens(SiapPartner $partner, int $amount, string $type, array $meta = []): SiapTokenTransaction
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Jumlah token kredit harus lebih dari 0.');
        }

        return DB::transaction(function () use ($partner, $amount, $type, $meta): SiapTokenTransaction {
            $wallet = $this->lockOrCreateWallet($partner);
            $wallet->available_tokens += $amount;

            if (in_array($type, [SiapTokenTransaction::TYPE_PURCHASE, SiapTokenTransaction::TYPE_ADMIN_GRANT], true)) {
                $wallet->lifetime_purchased_tokens += $amount;
            }

            $wallet->save();

            return SiapTokenTransaction::create([
                'siap_partner_id' => $partner->id,
                'counterparty_partner_id' => $meta['counterparty_partner_id'] ?? null,
                'type' => $type,
                'amount' => $amount,
                'balance_after' => $wallet->available_tokens,
                'unit_price_idr' => $meta['unit_price_idr'] ?? null,
                'total_price_idr' => $meta['total_price_idr'] ?? null,
                'reference_type' => $meta['reference_type'] ?? null,
                'reference_id' => $meta['reference_id'] ?? null,
                'payment_transaction_id' => $meta['payment_transaction_id'] ?? null,
                'created_by' => $meta['created_by'] ?? null,
                'notes' => $meta['notes'] ?? null,
                'created_at' => now(),
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function debitTokens(SiapPartner $partner, int $amount, string $type, array $meta = []): SiapTokenTransaction
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Jumlah token debit harus lebih dari 0.');
        }

        return DB::transaction(function () use ($partner, $amount, $type, $meta): SiapTokenTransaction {
            $wallet = $this->lockOrCreateWallet($partner);

            if ($wallet->available_tokens < $amount) {
                throw new InsufficientEntitlementException('Saldo token tidak mencukupi. Silakan isi ulang token atau aktifkan Paket Tahunan.');
            }

            $wallet->available_tokens -= $amount;
            if ($type === SiapTokenTransaction::TYPE_CONSUME) {
                $wallet->lifetime_consumed_tokens += $amount;
            }
            $wallet->save();

            return SiapTokenTransaction::create([
                'siap_partner_id' => $partner->id,
                'counterparty_partner_id' => $meta['counterparty_partner_id'] ?? null,
                'type' => $type,
                'amount' => -$amount,
                'balance_after' => $wallet->available_tokens,
                'unit_price_idr' => $meta['unit_price_idr'] ?? null,
                'total_price_idr' => $meta['total_price_idr'] ?? null,
                'reference_type' => $meta['reference_type'] ?? null,
                'reference_id' => $meta['reference_id'] ?? null,
                'payment_transaction_id' => $meta['payment_transaction_id'] ?? null,
                'created_by' => $meta['created_by'] ?? null,
                'notes' => $meta['notes'] ?? null,
                'created_at' => now(),
            ]);
        });
    }

    /**
     * @return array{out: SiapTokenTransaction, in: SiapTokenTransaction}
     */
    public function transferTokens(
        SiapPartner $from,
        SiapPartner $to,
        int $amount,
        ?User $actor = null,
        ?string $notes = null
    ): array {
        if (! $from->isDistributor()) {
            throw new InvalidArgumentException('Hanya Distributor yang dapat mentransfer token ke downline.');
        }

        if (! $this->treeService->isWithinSubtree($from, $to, false)) {
            throw new InvalidArgumentException('Penerima token harus berada di bawah jaringan Distributor ini.');
        }

        if ($amount <= 0) {
            throw new InvalidArgumentException('Jumlah transfer token minimal 1.');
        }

        return DB::transaction(function () use ($from, $to, $amount, $actor, $notes): array {
            $firstId = min($from->id, $to->id);
            $secondId = max($from->id, $to->id);

            $this->lockOrCreateWalletById($firstId);
            $this->lockOrCreateWalletById($secondId);

            $fromWallet = SiapWallet::where('siap_partner_id', $from->id)->lockForUpdate()->firstOrFail();
            $toWallet = SiapWallet::where('siap_partner_id', $to->id)->lockForUpdate()->firstOrFail();

            if ($fromWallet->available_tokens < $amount) {
                throw new InsufficientEntitlementException('Saldo token Distributor tidak mencukupi untuk transfer.');
            }

            $fromWallet->available_tokens -= $amount;
            $fromWallet->save();

            $toWallet->available_tokens += $amount;
            $toWallet->save();

            $now = now();
            $outTx = SiapTokenTransaction::create([
                'siap_partner_id' => $from->id,
                'counterparty_partner_id' => $to->id,
                'type' => SiapTokenTransaction::TYPE_TRANSFER_OUT,
                'amount' => -$amount,
                'balance_after' => $fromWallet->available_tokens,
                'created_by' => $actor?->id,
                'notes' => $notes ?: "Transfer token ke {$to->organization_name}",
                'created_at' => $now,
            ]);

            $inTx = SiapTokenTransaction::create([
                'siap_partner_id' => $to->id,
                'counterparty_partner_id' => $from->id,
                'type' => SiapTokenTransaction::TYPE_TRANSFER_IN,
                'amount' => $amount,
                'balance_after' => $toWallet->available_tokens,
                'reference_type' => SiapTokenTransaction::class,
                'reference_id' => $outTx->id,
                'created_by' => $actor?->id,
                'notes' => $notes ?: "Terima token dari {$from->organization_name}",
                'created_at' => $now,
            ]);

            return ['out' => $outTx, 'in' => $inTx];
        });
    }

    private function lockOrCreateWallet(SiapPartner $partner): SiapWallet
    {
        return $this->lockOrCreateWalletById($partner->id);
    }

    private function lockOrCreateWalletById(int $partnerId): SiapWallet
    {
        $wallet = SiapWallet::where('siap_partner_id', $partnerId)->lockForUpdate()->first();
        if (! $wallet) {
            $wallet = SiapWallet::create([
                'siap_partner_id' => $partnerId,
                'available_tokens' => 0,
                'reserved_tokens' => 0,
                'lifetime_purchased_tokens' => 0,
                'lifetime_consumed_tokens' => 0,
            ]);
            $wallet = SiapWallet::where('id', $wallet->id)->lockForUpdate()->firstOrFail();
        }

        return $wallet;
    }
}
