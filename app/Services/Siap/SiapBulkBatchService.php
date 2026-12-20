<?php

namespace App\Services\Siap;

use App\Models\SiapBulkBatch;
use App\Models\SiapBulkBatchItem;
use App\Models\SiapOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Layanan batch bulk sekolah SIAP.
 *
 * Bertugas menerbitkan kode sekali pakai per peserta beserta order SIAP-nya.
 * Dipakai oleh Admin SIAP saat mengonfirmasi pembayaran batch, serta oleh
 * seeder demo untuk menyiapkan contoh data siap pakai.
 */
class SiapBulkBatchService
{
    /**
     * Terbitkan kode sekali pakai + order PAID untuk seluruh peserta dalam batch.
     *
     * Method aman dipanggil ulang: batch yang sudah lunas tidak diproses lagi.
     *
     * @return array<int, string> Peta item_id => kode peserta
     */
    public function issueCodes(SiapBulkBatch $batch, ?int $paidById = null): array
    {
        return DB::transaction(function () use ($batch, $paidById): array {
            $batch->refresh();

            if ($batch->isPaid()) {
                return [];
            }

            $batch->load('items.assessment');

            $now = now();
            $generatedCodes = [];
            $issued = [];

            foreach ($batch->items as $item) {
                $code = $this->generateUniqueCode($generatedCodes);
                $normalPrice = (int) ($item->assessment?->normal_price ?? 150000);
                $finalPrice = (int) $batch->price_per_seat_idr;
                $discountAmount = max(0, $normalPrice - $finalPrice);

                $order = SiapOrder::create([
                    'user_id' => null,
                    'siap_assessment_id' => $item->siap_assessment_id,
                    'siap_attempt_id' => null,
                    'product_type' => SiapOrder::PRODUCT_ASSESSMENT_FULL,
                    'product_name' => 'Asesmen Lengkap SIAP — '.($item->assessment?->title ?? 'SIAP').' ('.$batch->school_name.')',
                    'participant_name' => $item->participant_name,
                    'email' => '-',
                    'parent_whatsapp' => Str::limit($batch->contact_phone ?: '-', 32, ''),
                    'parental_consent' => true,
                    'payment_method' => 'manual_bulk',
                    'normal_price' => $normalPrice,
                    'discount_amount' => $discountAmount,
                    'final_price' => $finalPrice,
                    'status' => SiapOrder::STATUS_PAID,
                    'paid_at' => $now,
                ]);

                $item->update([
                    'code' => $code,
                    'status' => SiapBulkBatchItem::STATUS_ISSUED,
                    'siap_order_id' => $order->id,
                ]);

                $issued[$item->id] = $code;
            }

            $quantity = count($issued);

            $batch->update([
                'status' => SiapBulkBatch::STATUS_PAID,
                'paid_at' => $now,
                'paid_by' => $paidById,
                'codes_generated_at' => $now,
                'quantity' => $quantity,
                'total_amount' => $quantity * (int) $batch->price_per_seat_idr,
            ]);

            return $issued;
        });
    }

    /**
     * Buat kode unik sekali pakai dengan format BLK-XXXX-XXXX.
     *
     * @param  array<string, bool>  $generatedCodes
     */
    public function generateUniqueCode(array &$generatedCodes = []): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

        do {
            $part1 = '';
            $part2 = '';
            for ($i = 0; $i < 4; $i++) {
                $part1 .= $chars[random_int(0, strlen($chars) - 1)];
                $part2 .= $chars[random_int(0, strlen($chars) - 1)];
            }
            $code = "BLK-{$part1}-{$part2}";
        } while (
            isset($generatedCodes[$code])
            || SiapBulkBatchItem::where('code', $code)->exists()
        );

        $generatedCodes[$code] = true;

        return $code;
    }
}
