<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Models\Athlete;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Adults only: every factory athlete carries the 18-or-over confirmation, recorded by the
 * member of staff who created them.
 *
 * @extends Factory<Athlete>
 */
class AthleteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $gender = fake()->randomElement(Gender::cases());

        return [
            'full_name' => fake()->firstName($gender->value).' '.fake()->lastName(),
            'gender' => $gender,
            'created_by' => User::factory(),
            'adult_confirmed_by' => fn (array $attributes) => $attributes['created_by'],
            'adult_confirmed_at' => now(),
        ];
    }

    public function male(): static
    {
        return $this->state(fn (array $attributes) => ['gender' => Gender::Male]);
    }

    public function female(): static
    {
        return $this->state(fn (array $attributes) => ['gender' => Gender::Female]);
    }
}
