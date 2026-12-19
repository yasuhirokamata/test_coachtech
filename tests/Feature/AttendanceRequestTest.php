<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Attendance;
use App\Models\BreakTime;
use App\Models\AttendanceRequest;
use App\Models\AttendanceRequestBreak;
use Illuminate\Foundation\Testing\RefreshDatabase;

class AttendanceRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private User $admin;
    private Attendance $attendance;

    protected function setUp(): void
    {
        parent::setUp();

        // 一般ユーザーを作成
        $this->user = User::factory()->create([
            'role' => 0,
        ]);

        // 管理者を作成
        $this->admin = User::factory()->create([
            'role' => 1,
        ]);

        // 勤怠データを作成
        $this->attendance = Attendance::factory()->create([
            'user_id' => $this->user->id,
            'work_date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'note' => '元の備考',
            'status' => 3,
        ]);

        // 元の休憩時間を作成
        BreakTime::factory()->create([
            'attendance_id' => $this->attendance->id,
            'break_start' => '12:00:00',
            'break_end' => '13:00:00',
        ]);
    }

    // テスト用の修正申請を作成
    private function createAttendanceApplication(int $status = 0): AttendanceRequest
    {
        return AttendanceRequest::factory()->create([
            'attendance_id' => $this->attendance->id,
            'requested_clock_in' => '08:50:00',
            'requested_clock_out' => '18:10:00',
            'note' => '修正申請テスト',
            'status' => $status,
        ]);
    }

    // 休憩時間の修正申請を作成
    private function createAttendanceApplicationBreak(
        AttendanceRequest $application
    ): void {
        AttendanceRequestBreak::factory()->create([
            'attendance_request_id' => $application->id,
            'requested_break_start' => '12:30:00',
            'requested_break_end' => '13:30:00',
        ]);
    }


    // ----------------------------------------
    // No.11 一般ユーザーの修正申請
    // ----------------------------------------

    // No.11-1 正常な修正申請が登録される
    public function test_application_registration(): void
    {
        $this->actingAs($this->user);

        $response = $this->post(
            '/attendance/' . $this->attendance->id,
            [
                'new_clock_in' => '08:50:00',
                'new_clock_out' => '18:10:00',
                'new_break_in' => ['12:30:00'],
                'new_break_out' => ['13:30:00'],
                'comment' => '修正申請テスト',
            ]
        );

        $response->assertRedirect('/attendance/list');

        // 修正申請の登録確認
        $this->assertDatabaseHas('attendance_requests', [
            'attendance_id' => $this->attendance->id,
            'requested_clock_in' => '08:50:00',
            'requested_clock_out' => '18:10:00',
            'note' => '修正申請テスト',
            'status' => 0,
        ]);

        $application = AttendanceRequest::where(
            'attendance_id',
            $this->attendance->id
        )->firstOrFail();

        // 休憩修正の登録確認
        $this->assertDatabaseHas('attendance_request_breaks', [
            'attendance_request_id' => $application->id,
            'requested_break_start' => '12:30:00',
            'requested_break_end' => '13:30:00',
        ]);

        // 承認前なので元の勤怠は変更されない
        $this->assertDatabaseHas('attendances', [
            'id' => $this->attendance->id,
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
    }


    // No.11-2 承認待ち一覧
    public function test_user_pending_application_list(): void
    {
        $application = $this->createAttendanceApplication(0);

        $this->actingAs($this->user);

        $response = $this->get(
            '/stamp_correction_request/list'
        );

        $response->assertStatus(200);

        $response->assertViewIs(
            'user.user-application-list'
        );

        $response->assertViewHas(
            'formattedApplications',
            function ($applications) use ($application) {
                return collect($applications)->contains(
                    fn ($item) =>
                        $item['id'] === $application->id
                        && $item['approval_status'] === '承認待ち'
                );
            }
        );
    }


    // No.11-3 承認済み一覧
    public function test_user_approved_application_list(): void
    {
        $application = $this->createAttendanceApplication(1);

        $this->actingAs($this->user);

        $response = $this->get(
            '/stamp_correction_request/list'
        );

        $response->assertStatus(200);

        $response->assertViewHas(
            'formattedApplications',
            function ($applications) use ($application) {
                return collect($applications)->contains(
                    fn ($item) =>
                        $item['id'] === $application->id
                        && $item['approval_status'] === '承認済み'
                );
            }
        );
    }


    // No.11-4 申請後の勤怠詳細
    public function test_user_application_detail(): void
    {
        $application = $this->createAttendanceApplication(0);

        $this->actingAs($this->user);

        $response = $this->get(
            '/attendance/' . $this->attendance->id
        );

        $response->assertStatus(200);

        $response->assertViewIs('user.user-detail');

        $response->assertViewHas(
            'data',
            function ($data) use ($application) {
                return $data['id'] === $this->attendance->id
                    && $data['application'] !== null
                    && $data['application']->id === $application->id;
            }
        );
    }


    // ----------------------------------------
    // No.15 管理者の修正申請承認
    // ----------------------------------------

    // No.15-1 管理者の承認待ち一覧
    public function test_admin_pending_application_list(): void
    {
        $application = $this->createAttendanceApplication(0);

        $this->actingAs($this->admin);

        $response = $this->get(
            '/stamp_correction_request/list'
        );

        $response->assertStatus(200);

        $response->assertViewIs(
            'admin.admin-application-list'
        );

        $response->assertViewHas(
            'applications',
            function ($applications) use ($application) {
                return $applications->contains(
                    fn ($item) =>
                        $item->id === $application->id
                        && $item->approval_status === '承認待ち'
                );
            }
        );
    }


    // No.15-2 管理者の承認済み一覧
    public function test_admin_approved_application_list(): void
    {
        $application = $this->createAttendanceApplication(1);

        $this->actingAs($this->admin);

        $response = $this->get(
            '/stamp_correction_request/list'
        );

        $response->assertStatus(200);

        $response->assertViewHas(
            'applications',
            function ($applications) use ($application) {
                return $applications->contains(
                    fn ($item) =>
                        $item->id === $application->id
                        && $item->approval_status === '承認済み'
                );
            }
        );
    }


    // No.15-3 管理者の申請詳細
    public function test_admin_application_detail(): void
    {
        $application = $this->createAttendanceApplication(0);

        $this->createAttendanceApplicationBreak($application);

        $this->actingAs($this->admin);

        $response = $this->get(
            '/stamp_correction_request/approve/' . $application->id
        );

        $response->assertStatus(200);

        $response->assertViewIs(
            'admin.admin-application-detail'
        );

        $response->assertViewHas(
            'application',
            function ($data) use ($application) {
                return $data->id === $application->id
                    && $data->approval_status === '承認待ち'
                    && $data->new_clock_in === '08:50:00'
                    && $data->new_clock_out === '18:10:00'
                    && $data->proposalBreaks->count() === 1
                    && $data->proposalBreaks[0]->break_in === '12:30:00';
            }
        );
    }


    // No.15-4 承認処理・勤怠情報の反映
    public function test_admin_approval(): void
    {
        $application = $this->createAttendanceApplication(0);

        $this->actingAs($this->admin);

        $response = $this->post(
            '/stamp_correction_request/approve/' . $application->id
        );

        $response->assertRedirect(
            '/stamp_correction_request/list'
        );

        // 承認済みになっている
        $this->assertDatabaseHas('attendance_requests', [
            'id' => $application->id,
            'status' => 1,
        ]);

        // 勤怠情報に修正内容が反映されている
        $this->assertDatabaseHas('attendances', [
            'id' => $this->attendance->id,
            'clock_in' => '08:50:00',
            'clock_out' => '18:10:00',
            'note' => '修正申請テスト',
        ]);
    }


    // No.15-5 承認後に休憩時間が反映される
    public function test_admin_approval_updates_break_time(): void
    {
        $application = $this->createAttendanceApplication(0);

        $this->createAttendanceApplicationBreak($application);

        $this->actingAs($this->admin);

        $response = $this->post(
            '/stamp_correction_request/approve/' . $application->id
        );

        $response->assertRedirect(
            '/stamp_correction_request/list'
        );

        // 申請が承認済みになっている
        $this->assertDatabaseHas('attendance_requests', [
            'id' => $application->id,
            'status' => 1,
        ]);

        // 申請した休憩時間が反映されたか確認
        $this->assertDatabaseHas('breaks', [
            'attendance_id' => $this->attendance->id,
            'break_start' => '12:30:00',
            'break_end' => '13:30:00',
        ]);
    }
}
