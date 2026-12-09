<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $firstName = strtoupper(fake()->firstName());
        $lastName = strtoupper(fake()->lastName());

        return [
            'email' => strtolower(fake()->unique()->safeEmail()),
            'password' => static::$password ??= Hash::make('Password1'),
            'last_name' => $lastName,
            'first_name' => $firstName,
            'middle_initial' => 'N/A',
            'full_name' => "{$lastName}, {$firstName}",
            'contact_number' => '0917' . fake()->numerify('#######'),
            'position' => 'Staff',
            'role' => 'facility_incharge',
            'status' => 'Active',
            'remember_token' => Str::random(10),
        ];
    }
}
