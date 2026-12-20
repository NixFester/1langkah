<?php

namespace Database\Factories;

use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PromoCode>
 */
class PromoCodeFactory extends Factory
{
    protected $model = PromoCode::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper($this->faker->unique()->bothify('PROMO-####')),
            'name' => $this->faker->words(3, true),
            'type' => PromoCode::TYPE_PERCENTAGE,
            'value' => 10,
            'channel' => PromoCode::CHANNEL_STORE,
            'product_type' => null,
            'max_uses' => null,
            'used_count' => 0,
            'min_purchase' => null,
            'max_discount' => null,
            'starts_at' => null,
            'expires_at' => null,
            'is_active' => true,
            'created_by' => User::factory(),
            'description' => null,
        ];
    }

    /**
     * Kode voucher SIAP bertipe harga final.
     */
    public function siapFinalPrice(int $finalPrice = 35000, ?string $productType = PromoCode::PRODUCT_ASSESSMENT_FULL): static
    {
        return $this->state(fn (): array => [
            'type' => PromoCode::TYPE_FINAL_PRICE,
            'value' => $finalPrice,
            'channel' => PromoCode::CHANNEL_SIAP,
            'product_type' => $productType,
        ]);
    }

    /**
     * Kode yang sudah tidak aktif.
     */
    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
