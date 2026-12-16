<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => (string) fake()->unique()->numerify('9#########'),
            'role' => 'CUSTOMER',
            'is_active' => true,
            'password' => 'password',
        ];
    }

    /** Full access — manages admin/staff accounts too. See User::isSuperAdmin(). */
    public function admin(): static
    {
        return $this->state(fn () => ['role' => 'SUPERADMIN']);
    }

    /** Scoped to Catalog + Orders in Atlas. See User::isStaff(). */
    public function staff(): static
    {
        return $this->state(fn () => ['role' => 'STAFF']);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
