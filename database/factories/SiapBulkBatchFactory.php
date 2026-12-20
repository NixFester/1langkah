<?php

namespace Database\Factories;

use App\Models\SiapBulkBatch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SiapBulkBatch>
 */
class SiapBulkBatchFactory extends Factory
{
    protected $model = SiapBulkBatch::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'school_name' => 'SMP '.Str::random(6),
            'contact_name' => $this->faker->name(),
            'contact_phone' => '08'.$this->faker->numerify('##########'),
            'price_per_seat_idr' => 150000,
            'total_amount' => 0,
            'quantity' => 0,
            'status' => SiapBulkBatch::STATUS_PENDING_PAYMENT,
            'notes' => null,
            'created_by' => User::factory(),
        ];
    }

    /**
     * Batch yang sudah lunas (kode boleh dibuat/diunduh).
     */
    public function paid(): static
    {
        return $this->state(fn (): array => [
            'status' => SiapBulkBatch::STATUS_PAID,
            'paid_at' => now(),
            'paid_by' => User::factory(),
        ]);
    }

    /**
     * Batch yang sudah diserahkan ke sekolah.
     */
    public function delivered(): static
    {
        return $this->state(fn (): array => [
            'status' => SiapBulkBatch::STATUS_DELIVERED,
            'paid_at' => now(),
            'paid_by' => User::factory(),
            'codes_generated_at' => now(),
        ]);
    }
}
