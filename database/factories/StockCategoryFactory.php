<?php

namespace Database\Factories;

use App\Models\StockCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockCategory>
 */
class StockCategoryFactory extends Factory
{
    protected $model = StockCategory::class;

    public function definition(): array
    {
        return [
            'name' => 'Category '.$this->faker->unique()->numerify('####'),
            'sort_order' => 0,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
