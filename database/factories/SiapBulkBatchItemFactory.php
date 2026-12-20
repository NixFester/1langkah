<?php

namespace Database\Factories;

use App\Models\SiapBulkBatch;
use App\Models\SiapBulkBatchItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SiapBulkBatchItem>
 */
class SiapBulkBatchItemFactory extends Factory
{
    protected $model = SiapBulkBatchItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'siap_bulk_batch_id' => SiapBulkBatch::factory(),
            'participant_name' => $this->faker->name(),
            'siap_assessment_id' => null,
            'code' => null,
            'status' => SiapBulkBatchItem::STATUS_PENDING,
            'used_at' => null,
            'used_by_user_id' => null,
            'siap_order_id' => null,
            'sort_order' => 0,
        ];
    }

    /**
     * Item yang sudah punya kode dan siap ditukar peserta.
     */
    public function issued(string $code): static
    {
        return $this->state(fn (): array => [
            'code' => $code,
            'status' => SiapBulkBatchItem::STATUS_ISSUED,
        ]);
    }

    /**
     * Item yang kodenya sudah dipakai peserta.
     */
    public function used(): static
    {
        return $this->state(fn (): array => [
            'code' => $this->faker->unique()->bothify('SIAP-??????'),
            'status' => SiapBulkBatchItem::STATUS_USED,
            'used_at' => now(),
            'used_by_user_id' => User::factory(),
        ]);
    }
}
