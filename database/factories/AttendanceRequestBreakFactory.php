<?php

namespace Database\Factories;

use App\Models\AttendanceRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

class AttendanceRequestBreakFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [

            'requested_break_start' => '12:00:00',

            'requested_break_end' => '13:00:00',

        ];
    }
}
