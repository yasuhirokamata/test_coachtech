<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class AttendanceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),

            'work_date' => fake()->date(),

            'clock_in' => '09:00:00',

            'clock_out' => '18:00:00',

            'note' => fake()->sentence(),

            'status' => 3,
        ];
    }
}