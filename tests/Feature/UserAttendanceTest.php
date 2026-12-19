<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Attendance;
use App\Models\BreakTime;
use Illuminate\Foundation\Testing\RefreshDatabase;

class UserAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Attendance $attendance;

    protected function setUp(): void
    {
        parent::setUp();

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
            'status' => 3,
        ]);

        // 休憩データを作成
        BreakTime::factory()->create([
            'attendance_id' => $this->attendance->id,
            'break_start' => '12:00:00',
            'break_end' => '13:00:00',
        ]);

        // 一般ユーザーとしてログイン
        $this->actingAs($this->user);
    }

    // バリデーション確認用の共通処理
    private function assertInvalidAttendance(
        array $changes,
        string $errorKey,
        string $message
    ): void {
        $data = array_merge([
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '勤怠修正のテスト',
        ], $changes);

        $response = $this->post(
            '/attendance/' . $this->attendance->id,
            $data
        );

        $response->assertSessionHasErrors([
            $errorKey => $message,
        ]);
    }

    // No.11-1 出勤時間が退勤時間より後
    public function test_invalid_clock_in(): void
    {
        $this->assertInvalidAttendance(
            ['new_clock_in' => '19:00'],
            'new_clock_in',
            '出勤時間が不適切な値です'
        );
    }

    // No.11-2 休憩開始時間が退勤時間より後
    public function test_invalid_break_start(): void
    {
        $this->assertInvalidAttendance(
            ['new_break_in' => ['19:00']],
            'new_break_in.0',
            '休憩時間が不適切な値です'
        );
    }

    // No.11-3 休憩終了時間が退勤時間より後
    public function test_invalid_break_end(): void
    {
        $this->assertInvalidAttendance(
            ['new_break_out' => ['19:00']],
            'new_break_out.0',
            '休憩時間もしくは退勤時間が不適切な値です'
        );
    }

    // No.11-4 備考未入力
    public function test_comment_required(): void
    {
        $this->assertInvalidAttendance(
            ['comment' => ''],
            'comment',
            '備考を記入してください'
        );
    }

    // No.9-1 当月の勤怠一覧を表示できる
    public function test_current_month_attendance_list(): void
    {
        // テスト中の日付を2026年12月15日に固定
        $this->travelTo('2026-12-15 12:00:00');

        $response = $this->get('/attendance/list');

        $response->assertStatus(200);

        $response->assertViewIs(
            'user.user-attendance-list'
        );

        // 当月の勤怠が一覧データに含まれる
        $response->assertViewHas(
            'formattedAttendanceRecords',
            function ($records) {
                return collect($records)->contains(
                    fn ($record) =>
                        $record['id'] === $this->attendance->id
                        && $record['date'] === '12/01'
                        && $record['clock_in'] === '09:00:00'
                        && $record['clock_out'] === '18:00:00'
                );
            }
        );

        // 月移動用の値を確認
        $response->assertViewHas(
            'previousMonth',
            '2026-11'
        );

        $response->assertViewHas(
            'nextMonth',
            '2027-01'
        );
    }

    // No.9-2 前月の勤怠一覧を表示できる
    public function test_previous_month_attendance_list(): void
    {
        // 前月の勤怠データを用意
        $previousAttendance = Attendance::factory()->create([
            'user_id' => $this->user->id,
            'work_date' => '2026-11-15',
            'clock_in' => '08:00:00',
            'clock_out' => '17:00:00',
        ]);

        $response = $this->get(
            '/attendance/list?date=2026-11-01'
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
    }

    // No.9-3 翌月の勤怠一覧を表示できる
    public function test_next_month_attendance_list(): void
    {
        // 翌月の勤怠データを用意
        $nextAttendance = Attendance::factory()->create([
            'user_id' => $this->user->id,
            'work_date' => '2027-01-15',
            'clock_in' => '10:00:00',
            'clock_out' => '19:00:00',
        ]);

        $response = $this->get(
            '/attendance/list?date=2027-01-01'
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
    }

    // No.10-1 勤怠詳細情報が正しく表示される
    public function test_attendance_detail(): void
    {
        $response = $this->get(
            '/attendance/' . $this->attendance->id
        );

        $response->assertStatus(200);

        $response->assertViewIs(
            'user.user-detail'
        );

        // ユーザー情報の確認
        $response->assertViewHas(
            'user',
            fn ($user) =>
                $user->id === $this->user->id
                && $user->name === $this->user->name
        );

        // 勤怠詳細情報の確認
        $response->assertViewHas(
            'data',
            function ($data) {
                return
                    $data['id'] === $this->attendance->id
                    && $data['year'] === '2026年'
                    && $data['date'] === '12月1日'
                    && $data['clock_in'] === '09:00:00'
                    && $data['clock_out'] === '18:00:00';
            }
        );
    }

    // No.10-2 休憩時間が正しく取得される
    public function test_attendance_detail_breaks(): void
    {
        $response = $this->get(
            '/attendance/' . $this->attendance->id
        );

        $response->assertStatus(200);

        $response->assertViewHas(
            'data',
            function ($data) {

                $breaks = $data['breaks'];

                return count($breaks) === 1
                    && $breaks[0]['break_in'] === '12:00:00'
                    && $breaks[0]['break_out'] === '13:00:00';
            }
        );
    }

}

