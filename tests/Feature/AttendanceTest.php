<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\BreakTime;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-15 12:00:00'));
        $this->user = User::factory()->create(['role' => 0]);
        $this->actingAs($this->user);
    }

    private function createTodayAttendance(array $changes = []): Attendance
    {
        return Attendance::factory()->create(array_merge([
            'user_id' => $this->user->id,
            'work_date' => '2026-12-15',
            'clock_in' => '09:00:00',
            'clock_out' => null,
            'status' => 1,
        ], $changes));
    }

    // No.4: 現在の日付と時刻
    public function test_current_date_and_time(): void
    {
        $response = $this->get('/attendance');

        $response->assertOk();
        $response->assertViewIs('user.attendance-register');
        $response->assertViewHas('formattedDate', Carbon::now()->isoFormat('YYYY年M月D日(ddd)'));
        $response->assertViewHas('formattedTime', '12:00');
    }

    // No.5: 勤怠ステータス
    public function test_status_off_duty(): void
    {
        $this->get('/attendance')->assertOk()->assertViewHas(
            'user', fn ($user) => $user->attendance_status === '勤務外'
        );
    }

    public function test_status_working(): void
    {
        $this->createTodayAttendance(['status' => 1]);
        $this->get('/attendance')->assertOk()->assertViewHas(
            'user', fn ($user) => $user->attendance_status === '出勤中'
        );
    }

    public function test_status_on_break(): void
    {
        $this->createTodayAttendance(['status' => 2]);
        $this->get('/attendance')->assertOk()->assertViewHas(
            'user', fn ($user) => $user->attendance_status === '休憩中'
        );
    }

    public function test_status_clocked_out(): void
    {
        $this->createTodayAttendance(['status' => 3, 'clock_out' => '18:00:00']);
        $this->get('/attendance')->assertOk()->assertViewHas(
            'user', fn ($user) => $user->attendance_status === '退勤済'
        );
    }

    // No.6: 出勤時刻の登録
    public function test_clock_in_creates_attendance(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15 09:00:00'));

        $this->post('/attendance', ['action' => 'clock_in'])
            ->assertRedirect('/attendance');

        $this->assertDatabaseHas('attendances', [
            'user_id' => $this->user->id,
            'clock_in' => '09:00:00',
            'status' => 1,
        ]);

        $attendance = Attendance::where(
            'user_id',
            $this->user->id
        )->firstOrFail();

        $this->assertSame(
            '2026-12-15',
            Carbon::parse($attendance->work_date)->format('Y-m-d')
        );
        $this->assertDatabaseCount('attendances', 1);
    }

    // No.6: 1日の出勤登録は1件だけ（現行ControllerではFAILの可能性あり）
    public function test_cannot_clock_in_twice_on_same_day(): void
    {
        $this->createTodayAttendance([
            'clock_out' => '18:00:00',
            'status' => 3,
        ]);

        $this->post('/attendance', ['action' => 'clock_in']);

        $this->assertDatabaseCount('attendances', 1);
    }

    // No.7: 休憩開始
    public function test_break_in_creates_open_break(): void
    {
        $attendance = $this->createTodayAttendance();

        $this->post('/attendance', ['action' => 'break_in'])
            ->assertRedirect('/attendance');

        $this->assertDatabaseHas('breaks', [
            'attendance_id' => $attendance->id,
            'break_start' => '12:00:00',
            'break_end' => null,
        ]);
        $this->assertSame(2, (int) $attendance->fresh()->status);
    }

    // No.7: 休憩終了
    public function test_break_out_closes_open_break(): void
    {
        $attendance = $this->createTodayAttendance(['status' => 2]);
        $break = BreakTime::factory()->create([
            'attendance_id' => $attendance->id,
            'break_start' => '11:30:00',
            'break_end' => null,
        ]);

        $this->post('/attendance', ['action' => 'break_out'])
            ->assertRedirect('/attendance');

        $this->assertDatabaseHas('breaks', [
            'id' => $break->id,
            'break_start' => '11:30:00',
            'break_end' => '12:00:00',
        ]);
        $this->assertSame(1, (int) $attendance->fresh()->status);
    }

    // No.7: 既存の休憩後、2回目の休憩を開始できる
    public function test_second_break_can_start(): void
    {
        $attendance = $this->createTodayAttendance();
        BreakTime::factory()->create([
            'attendance_id' => $attendance->id,
            'break_start' => '10:00:00',
            'break_end' => '10:15:00',
        ]);

        $this->post('/attendance', ['action' => 'break_in'])
            ->assertRedirect('/attendance');

        $this->assertSame(2, BreakTime::where('attendance_id', $attendance->id)->count());
        $this->assertDatabaseHas('breaks', [
            'attendance_id' => $attendance->id,
            'break_start' => '12:00:00',
            'break_end' => null,
        ]);
        $this->assertSame(2, (int) $attendance->fresh()->status);
    }

    // No.7: 2回目の休憩終了は未終了の休憩だけを更新する
    public function test_second_break_can_end(): void
    {
        $attendance = $this->createTodayAttendance(['status' => 2]);
        $firstBreak = BreakTime::factory()->create([
            'attendance_id' => $attendance->id,
            'break_start' => '10:00:00',
            'break_end' => '10:15:00',
        ]);
        $secondBreak = BreakTime::factory()->create([
            'attendance_id' => $attendance->id,
            'break_start' => '11:45:00',
            'break_end' => null,
        ]);

        $this->post('/attendance', ['action' => 'break_out'])
            ->assertRedirect('/attendance');

        $this->assertSame('10:15:00', $firstBreak->fresh()->break_end);
        $this->assertSame('12:00:00', $secondBreak->fresh()->break_end);
        $this->assertSame(1, (int) $attendance->fresh()->status);
    }

    // No.8: 退勤の登録
    public function test_clock_out_saves_time_and_status(): void
    {
        $attendance = $this->createTodayAttendance();

        $this->post('/attendance', ['action' => 'clock_out'])
            ->assertRedirect('/attendance');

        $this->assertDatabaseHas('attendances', [
            'id' => $attendance->id,
            'clock_out' => '12:00:00',
            'status' => 3,
        ]);
    }
}
