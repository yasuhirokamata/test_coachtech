<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Attendance;
use App\Models\BreakTime;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

class AdminStaffTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $user;
    private Attendance $attendance;

    protected function setUp(): void
    {
        parent::setUp();

        // 管理者を作成
        $this->admin = User::factory()->create([
            'role' => 1,
        ]);

        // 一般ユーザーを作成
        $this->user = User::factory()->create([
            'role' => 0,
            'name' => 'テストスタッフ',
            'email' => 'staff@example.com',
        ]);

        // 勤怠データを作成
        $this->attendance = Attendance::factory()->create([
            'user_id' => $this->user->id,
            'work_date' => '2026-12-15',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'note' => '通常勤務',
            'status' => 3,
        ]);

        // 休憩データを作成
        BreakTime::factory()->create([
            'attendance_id' => $this->attendance->id,
            'break_start' => '12:00:00',
            'break_end' => '13:00:00',
        ]);

        // 管理者としてログイン
        $this->actingAs($this->admin);
    }


    // ----------------------------------------
    // No.14-1 スタッフ一覧
    // ----------------------------------------

    public function test_staff_list(): void
    {
        $response = $this->get('/admin/staff/list');

        $response->assertStatus(200);

        $response->assertViewIs('admin.staff-list');

        // 一般ユーザーが一覧に含まれる
        $response->assertViewHas(
            'users',
            function ($users) {
                return $users->contains(
                    fn ($user) =>
                        $user->id === $this->user->id
                        && $user->name === 'テストスタッフ'
                        && $user->email === 'staff@example.com'
                );
            }
        );

        // 管理者はスタッフ一覧に含めない
        $response->assertViewHas(
            'users',
            function ($users) {
                return !$users->contains(
                    'id',
                    $this->admin->id
                );
            }
        );
    }


    // ----------------------------------------
    // No.14-2 スタッフ別勤怠一覧
    // ----------------------------------------

    public function test_staff_attendance_list(): void
    {
        $response = $this->get(
            '/admin/attendance/staff/' . $this->user->id
            . '?date=2026-12-01'
        );

        $response->assertStatus(200);

        $response->assertViewIs(
            'admin.staff-attendance-list'
        );

        // 選択したスタッフが正しい
        $response->assertViewHas(
            'user',
            fn ($user) =>
                $user->id === $this->user->id
        );

        // 勤怠情報が正しい
        $response->assertViewHas(
            'formattedAttendanceRecords',
            function ($records) {
                return collect($records)->contains(
                    fn ($record) =>
                        $record['id'] === $this->attendance->id
                        && $record['date'] === '12/15'
                        && $record['clock_in'] === '09:00'
                        && $record['clock_out'] === '18:00'
                        && $record['total_break_time'] === '1:00'
                        && $record['total_time'] === '8:00'
                );
            }
        );

        // 月移動用の値
        $response->assertViewHas(
            'previousMonth',
            '2026-11'
        );

        $response->assertViewHas(
            'nextMonth',
            '2027-01'
        );
    }


    // ----------------------------------------
    // No.14-3 前月の勤怠一覧
    // ----------------------------------------

    public function test_previous_month_attendance(): void
    {
        // 11月の勤怠データを作成
        $previousAttendance = Attendance::factory()->create([
            'user_id' => $this->user->id,
            'work_date' => '2026-11-15',
            'clock_in' => '08:00:00',
            'clock_out' => '17:00:00',
        ]);

        $response = $this->get(
            '/admin/attendance/staff/' . $this->user->id
            . '?date=2026-11-01'
        );

        $response->assertStatus(200);

        $response->assertViewHas(
            'formattedAttendanceRecords',
            function ($records) use ($previousAttendance) {
                return collect($records)->contains(
                    fn ($record) =>
                        $record['id'] === $previousAttendance->id
                        && $record['date'] === '11/15'
                );
            }
        );

        $response->assertViewHas(
            'previousMonth',
            '2026-10'
        );

        $response->assertViewHas(
            'nextMonth',
            '2026-12'
        );
    }


    // ----------------------------------------
    // No.14-4 翌月の勤怠一覧
    // ----------------------------------------

    public function test_next_month_attendance(): void
    {
        // 1月の勤怠データを作成
        $nextAttendance = Attendance::factory()->create([
            'user_id' => $this->user->id,
            'work_date' => '2027-01-15',
            'clock_in' => '10:00:00',
            'clock_out' => '19:00:00',
        ]);

        $response = $this->get(
            '/admin/attendance/staff/' . $this->user->id
            . '?date=2027-01-01'
        );

        $response->assertStatus(200);

        $response->assertViewHas(
            'formattedAttendanceRecords',
            function ($records) use ($nextAttendance) {
                return collect($records)->contains(
                    fn ($record) =>
                        $record['id'] === $nextAttendance->id
                        && $record['date'] === '01/15'
                );
            }
        );

        $response->assertViewHas(
            'previousMonth',
            '2026-12'
        );

        $response->assertViewHas(
            'nextMonth',
            '2027-02'
        );
    }


    // ----------------------------------------
    // No.14-5 勤怠詳細表示
    // ----------------------------------------

    public function test_staff_attendance_detail(): void
    {
        $response = $this->get(
            '/admin/attendance/' . $this->attendance->id
        );

        $response->assertStatus(200);

        $response->assertViewIs('admin.admin-detail');

        // スタッフ情報の確認
        $response->assertViewHas(
            'user',
            fn ($user) =>
                $user->id === $this->user->id
        );

        // 勤怠詳細の確認
        $response->assertViewHas(
            'attendanceRecord',
            function ($record) {
                return
                    $record['id'] === $this->attendance->id
                    && $record['year'] === '2026年'
                    && $record['date'] === '12月15日'
                    && $record['clock_in'] === '09:00'
                    && $record['clock_out'] === '18:00'
                    && count($record['breaks']) === 1
                    && $record['breaks'][0]['break_in'] === '12:00'
                    && $record['breaks'][0]['break_out'] === '13:00';
            }
        );
    }

    // ----------------------------------------
    // 応用機能：スタッフ別月次勤怠CSV出力
    // ----------------------------------------

    public function test_staff_attendance_csv_export(): void
    {
        $response = $this->post('/export', [
            'user_id' => $this->user->id,
            'year_month' => '2026-12',
        ]);

        // ダウンロードが成功する
        $response->assertStatus(200);

        // CSVファイルとしてダウンロードされる
        $response->assertDownload(
            'attendance_' . $this->user->id . '_2026_12.csv'
        );

        // CSVの内容を取得
        $content = $response->streamedContent();

        // UTF-8 BOMを除去
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);

        // 見出しを確認
        $this->assertStringContainsString(
            '日付,出勤,退勤,休憩,合計',
            $content
        );

        // 勤怠データを確認
        $this->assertStringContainsString(
            '12/15,09:00,18:00,1:00,8:00',
            $content
        );

        // 勤怠記録がない日を確認
        $this->assertStringContainsString(
            '12/01,,,,',
            $content
        );
    }

    // 一般ユーザーはCSV出力できない
    public function test_normal_user_cannot_export_csv(): void
    {
        // 一般ユーザーとしてログイン
        $this->actingAs($this->user);

        $response = $this->post('/export', [
            'user_id' => $this->user->id,
            'year_month' => '2026-12',
        ]);

        // アクセス拒否を確認
        $response->assertForbidden();
    }

    // 存在しないスタッフIDではCSV出力できない
    public function test_csv_export_invalid_user_id(): void
    {
        $response = $this->post('/export', [
            'user_id' => 999999,
            'year_month' => '2026-12',
        ]);

        $response->assertSessionHasErrors('user_id');
    }
    
    // 不正な年月ではCSV出力できない
    public function test_csv_export_invalid_year_month(): void
    {
        $response = $this->post('/export', [
            'user_id' => $this->user->id,
            'year_month' => 'invalid-month',
        ]);

        $response->assertSessionHasErrors('year_month');
    }
}
