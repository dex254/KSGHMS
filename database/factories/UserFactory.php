<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    public function definition(): array
    {
        return [
            'staff_number' => 'KSG'.fake()->unique()->numerify('#####'),
            'name' => fake()->name(),
            'email' => fake()->unique()->userName().'@ksg.ac.ke',
            'job_title' => fake()->jobTitle(),
            'department' => 'Hospitality',
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    /** Attach the given role keys after creation. */
    public function withRoles(string ...$keys): static
    {
        return $this->afterCreating(function (User $user) use ($keys) {
            $user->roles()->sync(Role::whereIn('key', $keys)->pluck('id'));
        });
    }
}
