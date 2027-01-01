<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\Attendance;
use App\Models\BreakTime;
use App\Models\AttendanceRequest;
use App\Models\AttendanceRequestBreak;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::create([
            'name' => '一般ユーザー1',
            'email' => 'user1@example.com',
            'password' => bcrypt('password'),
            'role' => 0,
            'email_verified_at' => now(),
        ]);
   
        User::create([
            'name' => '一般ユーザー2',
            'email' => 'user2@example.com',
            'password' => bcrypt('password'),
            'role' => 0,
            'email_verified_at' => now(),
        ]);

        User::create([
            'name' => '管理者',
            'email' => 'user3@example.com',
            'password' => bcrypt('password'),
            'role' => 1,
            'email_verified_at' => now(),
        ]);

        Attendance::factory()->count(20)->create();

        BreakTime::factory()->count(10)->create();

        AttendanceRequest::factory()->count(10)->create();

        AttendanceRequest::all()->each(function ($request) {

            AttendanceRequestBreak::factory()->create([
                'attendance_request_id' => $request->id,
                'requested_break_start' => '12:00:00',
                'requested_break_end' => '13:00:00',
            ]);

            AttendanceRequestBreak::factory()->create([
                'attendance_request_id' => $request->id,
                'requested_break_start' => '15:00:00',
                'requested_break_end' => '15:15:00',
            ]);
    });
    }
}