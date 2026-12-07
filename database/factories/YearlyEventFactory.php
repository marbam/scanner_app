<?php

namespace Database\Factories;

use App\Models\YearlyEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<YearlyEvent>
 */
class YearlyEventFactory extends Factory
{
    protected $model = YearlyEvent::class;

    public function definition(): array
    {
        return [
            'label' => fake()->unique()->words(2, true),
            'date' => fake()->date(),
            'remind_before' => true,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
