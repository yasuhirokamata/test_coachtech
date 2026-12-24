<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\AttendanceRequestBreak;
use Illuminate\Foundation\Testing\RefreshDatabase;

class AttendanceWithoutRecordTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        // 一般ユーザーを作成
        $this->user = User::factory()->create([
            'role' => 0,
        ]);

        $this->actingAs($this->user);

        // テスト日時を固定
        $this->travelTo('2026-12-23 12:00:00');
    }

    /**
     * No.1 勤怠実績のない日の詳細表示
     */
    public function test_attendance_detail_without_record(): void
    {
        $response = $this->get(
            '/attendance/date/2026-12-08'
        );

        $response->assertStatus(200);

        $response->assertViewIs(
            'user.user-detail'
        );

        $response->assertViewHas(
            'data',
            function ($data) {
                return
                    $data['year'] === '2026年'
                    && $data['date'] === '12月8日'
                    && $data['clock_in'] === ''
                    && $data['clock_out'] === ''
                    && $data['application'] === null;
            }
        );

        // 詳細を開いただけでは勤怠を作成しない
        $this->assertDatabaseMissing('attendances', [
            'user_id' => $this->user->id,
            'work_date' => '2026-12-08',
        ]);
    }

    /**
     * No.2 勤怠実績のない日の修正申請登録
     */
    public function test_application_without_attendance_record(): void
    {
        $response = $this->post(
            '/attendance/date/2026-12-08',
            [
                'new_clock_in' => '09:00',
                'new_clock_out' => '18:00',
                'new_break_in' => ['12:00'],
                'new_break_out' => ['13:00'],
                'comment' => '出張のため勤怠未登録',
            ]
        );

        $response->assertRedirect('/attendance/list');

        // 勤怠レコードが作成されたことを確認
        $attendance = Attendance::where(
            'user_id',
            $this->user->id
        )
        ->whereDate('work_date', '2026-12-08')
        ->first();

        $this->assertNotNull($attendance);

        // 承認前は勤怠実績に反映しない
        $this->assertNull($attendance->clock_in);
        $this->assertNull($attendance->clock_out);

        // 修正申請が承認待ちで登録されている
        $this->assertDatabaseHas('attendance_requests', [
            'attendance_id' => $attendance->id,
            'requested_clock_in' => '09:00',
            'requested_clock_out' => '18:00',
            'note' => '出張のため勤怠未登録',
            'status' => 0,
        ]);

        // 申請された休憩時間を確認
        $application = AttendanceRequest::where(
            'attendance_id',
            $attendance->id
        )->first();

        $this->assertDatabaseHas(
            'attendance_request_breaks',
            [
                'attendance_request_id' => $application->id,
                'requested_break_start' => '12:00',
                'requested_break_end' => '13:00',
            ]
        );
    }

    /**
     * No.3 同じ日付への承認待ち申請の重複防止
     */
    public function test_cannot_apply_twice_for_same_date(): void
    {
        $url = '/attendance/date/2026-12-08';

        $data = [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '出張のため勤怠未登録',
        ];

        // 1回目の申請
        $firstResponse = $this->post($url, $data);

        $firstResponse->assertRedirect('/attendance/list');

        $attendance = Attendance::where(
            'user_id',
            $this->user->id
        )
        ->whereDate('work_date', '2026-12-08')
        ->firstOrFail();

        $this->assertEquals(
            1,
            AttendanceRequest::where(
                'attendance_id',
                $attendance->id
            )->count()
        );

        // 同じ日付へ2回目の申請
        $secondResponse = $this->post($url, $data);

        // 承認待ち申請があるため拒否される
        $secondResponse->assertStatus(409);

        // 申請件数が増えていないことを確認
        $this->assertEquals(
            1,
            AttendanceRequest::where(
                'attendance_id',
                $attendance->id
            )->count()
        );

        // 勤怠レコードも重複していないことを確認
        $this->assertEquals(
            1,
            Attendance::where(
                'user_id',
                $this->user->id
            )
            ->whereDate('work_date', '2026-12-08')
            ->count()
        );
    }
    /**
     * No.4 出勤時刻が退勤時刻より後の場合は申請できない
     */
    public function test_invalid_work_time(): void
    {
        $response = $this->post(
            '/attendance/date/2026-12-08',
            [
                'new_clock_in' => '18:00',
                'new_clock_out' => '09:00',
                'new_break_in' => [''],
                'new_break_out' => [''],
                'comment' => '出張のため勤怠未登録',
            ]
        );

        // 出勤時刻のバリデーションエラー
        $response->assertSessionHasErrors('new_clock_in');

        // 勤怠レコードが作成されていない
        $this->assertDatabaseMissing('attendances', [
            'user_id' => $this->user->id,
            'work_date' => '2026-12-08',
        ]);

        // 修正申請も登録されていない
        $this->assertDatabaseCount('attendance_requests', 0);
    }
    /**
     * No.5 当日・未来日の申請を拒否する
     */
    public function test_cannot_apply_for_today_or_future(): void
    {
        $data = [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '勤怠未登録',
        ];

        // テスト日時は setUp() で2026年12月23日に固定済み

        // 当日の申請
        $todayResponse = $this->post(
            '/attendance/date/2026-12-23',
            $data
        );

        $todayResponse->assertStatus(403);

        // 未来日の申請
        $futureResponse = $this->post(
            '/attendance/date/2026-12-24',
            $data
        );

        $futureResponse->assertStatus(403);

        // 申請データが作成されていないことを確認
        $this->assertDatabaseCount('attendance_requests', 0);

        // 勤怠レコードも作成されていないことを確認
        $this->assertDatabaseCount('attendances', 0);
    }
    /**
     * No.6 管理者承認後に勤怠実績へ反映される
     */
    public function test_approval_updates_attendance_without_record(): void
    {
        // 管理者を作成
        $admin = User::factory()->create([
            'role' => 1,
        ]);

        // 一般ユーザーとして修正申請
        $response = $this->post(
            '/attendance/date/2026-12-08',
            [
                'new_clock_in' => '09:00',
                'new_clock_out' => '18:00',
                'new_break_in' => ['12:00'],
                'new_break_out' => ['13:00'],
                'comment' => '出張のため勤怠未登録',
            ]
        );

        $response->assertRedirect('/attendance/list');

        // 作成された勤怠と修正申請を取得
        $attendance = Attendance::where(
            'user_id',
            $this->user->id
        )
        ->whereDate('work_date', '2026-12-08')
        ->firstOrFail();

        $application = AttendanceRequest::where(
            'attendance_id',
            $attendance->id
        )->firstOrFail();

        // 管理者としてログイン
        $this->actingAs($admin);

        // 修正申請を承認
        $approvalResponse = $this->post(
            '/stamp_correction_request/approve/' . $application->id
        );

        $approvalResponse->assertRedirect(
            '/stamp_correction_request/list'
        );

        // 勤怠実績に反映されていることを確認
        $this->assertDatabaseHas('attendances', [
            'id' => $attendance->id,
            'clock_in' => '09:00',
            'clock_out' => '18:00',
            'note' => '出張のため勤怠未登録',
        ]);

        // 申請が承認済みになっていることを確認
        $this->assertDatabaseHas('attendance_requests', [
            'id' => $application->id,
            'status' => 1,
        ]);

        // 休憩時間が反映されていることを確認
        $this->assertDatabaseHas('breaks', [
            'attendance_id' => $attendance->id,
            'break_start' => '12:00',
            'break_end' => '13:00',
        ]);
    }
}


