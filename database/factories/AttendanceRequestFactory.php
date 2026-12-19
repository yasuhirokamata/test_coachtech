<?php

namespace Database\Factories;

use App\Models\Attendance;
use Illuminate\Database\Eloquent\Factories\Factory;

class AttendanceRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'attendance_id' => Attendance::factory(),

            'requested_clock_in' => '08:50:00',

            'requested_clock_out' => '18:10:00',

            'note' => fake()->sentence(),

            'status' => 0,
        ];
    }
}