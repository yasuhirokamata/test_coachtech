<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Attendance;
use App\Models\BreakTime;
use Illuminate\Foundation\Testing\RefreshDatabase;

class AdminAttendanceTest extends TestCase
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
        ]);

        // 勤怠データを作成
        $this->attendance = Attendance::factory()->create([
            'user_id' => $this->user->id,
            'work_date' => '2026-12-01',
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
    // No.12 管理者勤怠一覧
    // ----------------------------------------


    // No.12-1 当日の勤怠一覧
    public function test_current_day_attendance_list(): void
    {
        $this->travelTo('2026-12-01 10:00:00');

        $response = $this->get('/admin/attendance/list');

        $response->assertStatus(200);

        $response->assertViewIs(
            'admin.admin-attendance-list'
        );

        $response->assertViewHas(
            'attendanceRecords',
            function ($records) {
                return $records->contains(
                    'id',
                    $this->attendance->id
                );
            }
        );

        $response->assertViewHas(
            'previousDay',
            '2026-11-30'
        );

        $response->assertViewHas(
            'nextDay',
            '2026-12-02'
        );

        $response->assertViewHas(
            'users',
            function ($users) {
                return $users->contains('id', $this->user->id)
                    && !$users->contains('id', $this->admin->id);
            }
        );
    }


    // No.12-2 前日の勤怠一覧
    public function test_previous_day_attendance_list(): void
    {
        $previousAttendance = Attendance::factory()->create([
            'user_id' => $this->user->id,
            'work_date' => '2026-11-30',
            'clock_in' => '08:00:00',
            'clock_out' => '17:00:00',
        ]);

        $response = $this->get(
            '/admin/attendance/list?date=2026-11-30'
        );

        $response->assertStatus(200);

        $response->assertViewHas(
            'attendanceRecords',
            function ($records) use ($previousAttendance) {
                return $records->contains(
                    'id',
                    $previousAttendance->id
                );
            }
        );
    }


    // No.12-3 翌日の勤怠一覧
    public function test_next_day_attendance_list(): void
    {
        $nextAttendance = Attendance::factory()->create([
            'user_id' => $this->user->id,
            'work_date' => '2026-12-02',
            'clock_in' => '10:00:00',
            'clock_out' => '19:00:00',
        ]);

        $response = $this->get(
            '/admin/attendance/list?date=2026-12-02'
        );

        $response->assertStatus(200);

        $response->assertViewHas(
            'attendanceRecords',
            function ($records) use ($nextAttendance) {
                return $records->contains(
                    'id',
                    $nextAttendance->id
                );
            }
        );
    }


    // ----------------------------------------
    // No.13 管理者勤怠詳細・修正
    // ----------------------------------------


    // No.13-1 勤怠詳細表示
    public function test_attendance_detail(): void
    {
        $response = $this->get(
            '/admin/attendance/' . $this->attendance->id
        );

        $response->assertStatus(200);

        $response->assertViewIs(
            'admin.admin-detail'
        );

        $response->assertViewHas(
            'user',
            fn ($user) =>
                $user->id === $this->user->id
        );

        $response->assertViewHas(
            'attendanceRecord',
            function ($record) {
                return
                    $record['id'] === $this->attendance->id
                    && $record['year'] === '2026年'
                    && $record['date'] === '12月1日'
                    && $record['clock_in'] === '09:00:00'
                    && $record['clock_out'] === '18:00:00'
                    && $record['comment'] === '通常勤務'
                    && count($record['breaks']) === 1
                    && $record['breaks'][0]['break_in'] === '12:00:00'
                    && $record['breaks'][0]['break_out'] === '13:00:00';
            }
        );
    }


    // バリデーション用の共通処理
    private function assertInvalidAttendance(
        array $changes,
        string $errorKey,
        string $message
    ): void {

        $data = array_merge([
            'new_clock_in' => '09:00:00',
            'new_clock_out' => '18:00:00',
            'new_break_in' => ['12:00:00'],
            'new_break_out' => ['13:00:00'],
            'comment' => '勤怠修正テスト',
        ], $changes);

        $response = $this->post(
            '/attendance/' . $this->attendance->id,
            $data
        );

        $response->assertSessionHasErrors([
            $errorKey => $message,
        ]);

        // エラーの場合、元の勤怠情報が変更されない
        $this->attendance->refresh();

        $this->assertEquals(
            '09:00:00',
            $this->attendance->clock_in
        );

        $this->assertEquals(
            '18:00:00',
            $this->attendance->clock_out
        );

        $this->assertEquals(
            '通常勤務',
            $this->attendance->note
        );
    }


    // No.13-2 出勤時間が退勤時間より後
    public function test_invalid_clock_in(): void
    {
        $this->assertInvalidAttendance(
            ['new_clock_in' => '19:00:00'],
            'new_clock_in',
            '出勤時間もしくは退勤時間が不適切な値です'
        );
    }


    // No.13-3 休憩開始が退勤より後
    public function test_invalid_break_start(): void
    {
        $this->assertInvalidAttendance(
            ['new_break_in' => ['19:00:00']],
            'new_break_in.0',
            '休憩時間が不適切な値です'
        );
    }


    // No.13-4 休憩終了が退勤より後
    public function test_invalid_break_end(): void
    {
        $this->assertInvalidAttendance(
            ['new_break_out' => ['19:00:00']],
            'new_break_out.0',
            '休憩時間もしくは退勤時間が不適切な値です'
        );
    }


    // No.13-5 備考未入力
    public function test_comment_required(): void
    {
        $this->assertInvalidAttendance(
            ['comment' => ''],
            'comment',
            '備考を記入してください'
        );
    }


    // No.13-6 正常な勤怠修正
    public function test_attendance_update(): void
    {
        $response = $this->post(
            '/attendance/' . $this->attendance->id,
            [
                'new_clock_in' => '09:30:00',
                'new_clock_out' => '18:30:00',
                'new_break_in' => [
                    0 => '12:30:00',
                    1 => '15:00:00',
                ],
                'new_break_out' => [
                    0 => '13:30:00',
                    1 => '15:15:00',
                ],
                'comment' => '管理者による修正',
            ]
        );

        $response->assertRedirect(
            '/admin/attendance/list'
        );

        // 出勤・退勤・備考が更新されたことを確認
        $this->assertDatabaseHas('attendances', [
            'id' => $this->attendance->id,
            'clock_in' => '09:30:00',
            'clock_out' => '18:30:00',
            'note' => '管理者による修正',
        ]);

        // 既存の休憩が更新されたことを確認
        $this->assertDatabaseHas('breaks', [
            'attendance_id' => $this->attendance->id,
            'break_start' => '12:30:00',
            'break_end' => '13:30:00',
        ]);

        // 新しい休憩が追加されたことを確認
        $this->assertDatabaseHas('breaks', [
            'attendance_id' => $this->attendance->id,
            'break_start' => '15:00:00',
            'break_end' => '15:15:00',
        ]);

        // 休憩は合計2件
        $this->assertEquals(
            2,
            BreakTime::where(
                'attendance_id',
                $this->attendance->id
            )->count()
        );
    }
}

