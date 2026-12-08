<?php

namespace Database\Factories;

use App\Models\AcquisitionGoodie;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AcquisitionGoodie>
 */
class AcquisitionGoodieFactory extends Factory
{
    public function definition(): array
    {
        return [
            'milestone_order_number' => 1,
            'name' => fake()->words(2, true),
            'description' => fake()->sentence(),
            'image' => null,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
