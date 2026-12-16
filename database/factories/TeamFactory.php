<?php

namespace Database\Factories;

use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Team>
 */
class TeamFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $sport = fake()->randomElement(['Rugby League', 'Netball', 'Football', 'Basketball', 'Athletics']);

        return [
            // Unique-ish so factory teams never collide on name.
            'name' => fake()->unique()->city().' '.$sport,
            'sport' => $sport,
            'created_by' => User::factory(),
        ];
    }
}
