<?php

namespace Database\Factories;

use App\Models\SavedPaymentMethod;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SavedPaymentMethod>
 */
class SavedPaymentMethodFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'gateway' => 'stripe',
            'gateway_pm_id' => 'pm_'.fake()->regexify('[A-Za-z0-9]{16}'),
            'brand' => fake()->randomElement(['visa', 'mastercard', 'amex']),
            'last4' => (string) fake()->numberBetween(1000, 9999),
            'exp_month' => fake()->numberBetween(1, 12),
            'exp_year' => fake()->numberBetween((int) now()->format('Y') + 1, (int) now()->format('Y') + 5),
            'is_default' => false,
        ];
    }

    public function defaultCard(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_default' => true,
        ]);
    }
}
