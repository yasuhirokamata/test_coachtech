<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Carbon\Carbon;
use App\Models\Attendance;
use App\Models\BreakTime;

class AttendanceReportTest extends TestCase
{
    use RefreshDatabase;

    // 未ログインユーザーはレポートを表示できない
    public function test_guest_cannot_access_report(): void
    {
        $response = $this->get('/attendance/report');

        $response->assertRedirect('/login');
    }

    // メール未認証の一般ユーザーはレポートを表示できない
    public function test_unverified_user_cannot_access_report(): void
    {
        $user = User::factory()->unverified()->create([
            'role' => 0,
        ]);

        $response = $this->actingAs($user)
            ->get('/attendance/report');

        $response->assertRedirect(route('verification.notice'));
    }

    // 管理者は一般ユーザー用レポートを表示できない
    public function test_admin_cannot_access_report(): void
    {
        $admin = User::factory()->create([
            'role' => 1,
        ]);

        $response = $this->actingAs($admin)
            ->get('/attendance/report');

        $response->assertForbidden();
    }
    // 認証済み一般ユーザーはレポートを表示できる
    public function test_verified_user_can_access_report(): void
    {
        $user = User::factory()->create([
            'role' => 0,
        ]);

        $response = $this->actingAs($user)
            ->get('/attendance/report');

        $response->assertOk();

        $response->assertViewIs('reports.index');

        $response->assertViewHas('summary');
        $response->assertViewHas('monthlyTrend');
        $response->assertViewHas('anomalies');
    }
    // 当月を含む直近6か月が表示される
    public function test_report_displays_last_six_months(): void
    {
        Carbon::setTestNow(
            Carbon::create(2026, 12, 15, 12, 0, 0)
        );

        try {
            $user = User::factory()->create([
                'role' => 0,
            ]);

            $response = $this->actingAs($user)
                ->get('/attendance/report');

            $response->assertOk();

            $response->assertViewHas(
                'monthlyTrend',
                function ($monthlyTrend) {
                    $months = array_column($monthlyTrend, 'month');

                    return $months === [
                        '2026-07',
                        '2026-08',
                        '2026-09',
                        '2026-10',
                        '2026-11',
                        '2026-12',
                    ];
                }
            );
        } finally {
            Carbon::setTestNow();
        }
    }
    // 総労働時間・総残業時間・平均労働時間を確認
    public function test_report_summary_calculation(): void
    {
        Carbon::setTestNow(
            Carbon::create(2026, 12, 15, 12, 0, 0)
        );

        try {
            $user = User::factory()->create([
                'role' => 0,
            ]);

            // 12月10日：実労働8時間
            $attendance1 = Attendance::factory()->create([
                'user_id' => $user->id,
                'work_date' => '2026-12-10',
                'clock_in' => '09:00:00',
                'clock_out' => '18:00:00',
            ]);

            BreakTime::factory()->create([
                'attendance_id' => $attendance1->id,
                'break_start' => '12:00:00',
                'break_end' => '13:00:00',
            ]);

            // 12月11日：実労働10時間
            $attendance2 = Attendance::factory()->create([
                'user_id' => $user->id,
                'work_date' => '2026-12-11',
                'clock_in' => '09:00:00',
                'clock_out' => '20:00:00',
            ]);

            BreakTime::factory()->create([
                'attendance_id' => $attendance2->id,
                'break_start' => '12:00:00',
                'break_end' => '13:00:00',
            ]);

            $response = $this->actingAs($user)
                ->get('/attendance/report');

            $response->assertOk();

            $response->assertViewHas(
                'summary',
                function ($summary) {
                    return
                        $summary['total_work_minutes'] === 1080
                        && $summary['total_overtime_minutes'] === 120
                        && $summary['avg_work_minutes'] === 540;
                }
            );
        } finally {
            Carbon::setTestNow();
        }
    }
    // 月ごとの労働時間・残業時間を正しく集計する
    public function test_report_monthly_trend_calculation(): void
    {
        Carbon::setTestNow(
            Carbon::create(2026, 12, 15, 12, 0, 0)
        );

        try {
            $user = User::factory()->create([
                'role' => 0,
            ]);

            // 11月：実労働8時間
            $novemberAttendance = Attendance::factory()->create([
                'user_id' => $user->id,
                'work_date' => '2026-11-10',
                'clock_in' => '09:00:00',
                'clock_out' => '18:00:00',
            ]);

            BreakTime::factory()->create([
                'attendance_id' => $novemberAttendance->id,
                'break_start' => '12:00:00',
                'break_end' => '13:00:00',
            ]);

            // 12月：実労働10時間、残業2時間
            $decemberAttendance = Attendance::factory()->create([
                'user_id' => $user->id,
                'work_date' => '2026-12-10',
                'clock_in' => '09:00:00',
                'clock_out' => '20:00:00',
            ]);

            BreakTime::factory()->create([
                'attendance_id' => $decemberAttendance->id,
                'break_start' => '12:00:00',
                'break_end' => '13:00:00',
            ]);

            $response = $this->actingAs($user)
                ->get('/attendance/report');

            $response->assertOk();

            $response->assertViewHas(
                'monthlyTrend',
                function ($monthlyTrend) {
                    $reports = collect($monthlyTrend)->keyBy('month');

                    return
                        $reports['2026-11']['work_minutes'] === 480
                        && $reports['2026-11']['overtime_minutes'] === 0
                        && $reports['2026-12']['work_minutes'] === 600
                        && $reports['2026-12']['overtime_minutes'] === 120;
                }
            );
        } finally {
            Carbon::setTestNow();
        }
    }
    // 今月の遅刻・早退・長時間労働を集計する
    public function test_report_anomaly_calculation(): void
    {
        Carbon::setTestNow(
            Carbon::create(2026, 12, 15, 12, 0, 0)
        );

        try {
            $user = User::factory()->create([
                'role' => 0,
            ]);

            // 当月の勤怠データ
            $records = [
                // 遅刻：09:30出勤
                ['2026-12-01', '09:30:00', '18:00:00'],

                // 早退：17:00退勤
                ['2026-12-02', '09:00:00', '17:00:00'],

                // 長時間労働：実労働11時間
                ['2026-12-03', '08:00:00', '20:00:00'],

                // 通常勤務
                ['2026-12-04', '09:00:00', '18:00:00'],

                // 前月の遅刻（当月には含めない）
                ['2026-11-10', '10:00:00', '18:00:00'],
            ];

            foreach ($records as [$date, $clockIn, $clockOut]) {
                $attendance = Attendance::factory()->create([
                    'user_id' => $user->id,
                    'work_date' => $date,
                    'clock_in' => $clockIn,
                    'clock_out' => $clockOut,
                ]);

                BreakTime::factory()->create([
                    'attendance_id' => $attendance->id,
                    'break_start' => '12:00:00',
                    'break_end' => '13:00:00',
                ]);
            }

            $response = $this->actingAs($user)
                ->get('/attendance/report');

            $response->assertOk();

            $response->assertViewHas(
                'anomalies',
                function ($anomalies) {
                    return
                        $anomalies['late_count'] === 1
                        && $anomalies['early_leave_count'] === 1
                        && $anomalies['long_work_count'] === 1;
                }
            );
        } finally {
            Carbon::setTestNow();
        }
    }
    // 他ユーザーの勤怠はレポートに含めない
    public function test_report_excludes_other_users_attendance(): void
    {
        Carbon::setTestNow(
            Carbon::create(2026, 12, 15, 12, 0, 0)
        );

        try {
            $user = User::factory()->create([
                'role' => 0,
            ]);

            $otherUser = User::factory()->create([
                'role' => 0,
            ]);

            // 本人の勤怠：8時間
            $ownAttendance = Attendance::factory()->create([
                'user_id' => $user->id,
                'work_date' => '2026-12-10',
                'clock_in' => '09:00:00',
                'clock_out' => '18:00:00',
            ]);

            BreakTime::factory()->create([
                'attendance_id' => $ownAttendance->id,
                'break_start' => '12:00:00',
                'break_end' => '13:00:00',
            ]);

            // 他ユーザーの勤怠：10時間
            $otherAttendance = Attendance::factory()->create([
                'user_id' => $otherUser->id,
                'work_date' => '2026-12-10',
                'clock_in' => '09:00:00',
                'clock_out' => '20:00:00',
            ]);

            BreakTime::factory()->create([
                'attendance_id' => $otherAttendance->id,
                'break_start' => '12:00:00',
                'break_end' => '13:00:00',
            ]);

            $response = $this->actingAs($user)
                ->get('/attendance/report');

            $response->assertOk();

            $response->assertViewHas(
                'summary',
                function ($summary) {
                    return
                        $summary['total_work_minutes'] === 480
                        && $summary['total_overtime_minutes'] === 0
                        && $summary['avg_work_minutes'] === 480;
                }
            );
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
     * 勤怠データがない月は労働時間・残業時間を0として表示する
     */
    public function test_report_shows_zero_for_month_without_attendance(): void
    {
        Carbon::setTestNow(
            Carbon::create(2026, 12, 15, 12, 0, 0)
        );

        try {
            $user = User::factory()->create([
                'role' => 0,
            ]);

            // 12月のみ勤怠データを作成
            $attendance = Attendance::factory()->create([
                'user_id' => $user->id,
                'work_date' => '2026-12-10',
                'clock_in' => '09:00:00',
                'clock_out' => '18:00:00',
            ]);

            BreakTime::factory()->create([
                'attendance_id' => $attendance->id,
                'break_start' => '12:00:00',
                'break_end' => '13:00:00',
            ]);

            $response = $this->actingAs($user)
                ->get('/attendance/report');

            $response->assertOk();

            $response->assertViewHas(
                'monthlyTrend',
                function ($monthlyTrend) {
                    $reports = collect($monthlyTrend)->keyBy('month');

                    return
                        $reports['2026-11']['work_minutes'] === 0
                        && $reports['2026-11']['overtime_minutes'] === 0
                        && $reports['2026-12']['work_minutes'] === 480;
                }
            );
        } finally {
            Carbon::setTestNow();
        }
    }
}
