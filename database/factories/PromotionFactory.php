<?php

namespace Database\Factories;

use App\Modules\Catalog\Models\Promotion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Promotion>
 */
class PromotionFactory extends Factory
{
    protected $model = Promotion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('PROMO????')),
            'name' => fake()->words(2, true),
            'kind' => 'percent',
            'value' => fake()->numberBetween(5, 50),
            'is_active' => true,
            'starts_at' => now(),
            'ends_at' => null,
        ];
    }
}
