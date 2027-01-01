<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceRecordApiTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 未認証ユーザーは勤怠を登録できない
     */
    public function test_guest_cannot_store_attendance(): void
    {
        $response = $this->postJson('/api/v1/attendance-records', [
            'date' => '2026-12-30',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => 'API登録テスト',
        ]);

        $response->assertStatus(401);
    }

    /**
     * 認証済みユーザーは勤怠を登録できる
     */
    public function test_authenticated_user_can_store_attendance(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/attendance-records', [
            'date' => '2026-12-30',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => 'API登録テスト',
        ]);

        $response->assertStatus(201);

        $response->assertJsonPath('data.user_id', $user->id);
        $response->assertJsonPath('data.date', '2026-12-30');

        $this->assertDatabaseHas('attendances', [
            'user_id' => $user->id,
            'work_date' => '2026-12-30',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'note' => 'API登録テスト',
        ]);
    }

    /**
     * POSTで他人のuser_idを指定しても認証ユーザーの勤怠として登録される
     */
    public function test_store_uses_authenticated_user_id(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/attendance-records', [
            'user_id' => $otherUser->id,
            'date' => '2026-12-30',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => 'ユーザーID確認テスト',
        ]);

        $response->assertStatus(201);

        $response->assertJsonPath('data.user_id', $user->id);

        $this->assertDatabaseHas('attendances', [
            'user_id' => $user->id,
            'work_date' => '2026-12-30',
        ]);

        $this->assertDatabaseMissing('attendances', [
            'user_id' => $otherUser->id,
            'work_date' => '2026-12-30',
        ]);
    }

    /**
     * 認証済みユーザーは自分の勤怠をPATCHで更新できる
     */
    public function test_authenticated_user_can_patch_own_attendance(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $attendance = \App\Models\Attendance::factory()->create([
            'user_id' => $user->id,
            'work_date' => '2026-12-30',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
            'note' => '更新前',
        ]);

        $response = $this->patchJson(
            "/api/v1/attendance-records/{$attendance->id}",
            [
                'clock_out' => '19:00:00',
                'comment' => 'PATCH更新テスト',
            ]
        );

        $response->assertSuccessful();

        $response->assertJsonPath('data.comment', 'PATCH更新テスト');

        $this->assertDatabaseHas('attendances', [
            'id' => $attendance->id,
            'clock_out' => '19:00:00',
            'note' => 'PATCH更新テスト',
        ]);
    }

    /**
     * 認証済みユーザーは自分の勤怠をPUTで更新できる
     */
    public function test_authenticated_user_can_put_own_attendance(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $attendance = \App\Models\Attendance::factory()->create([
            'user_id' => $user->id,
            'work_date' => '2026-12-30',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
            'note' => '更新前',
        ]);

        $response = $this->putJson(
            "/api/v1/attendance-records/{$attendance->id}",
            [
                'date' => '2026-12-31',
                'clock_in' => '10:00:00',
                'clock_out' => '19:00:00',
                'comment' => 'PUT更新テスト',
            ]
        );

        $response->assertSuccessful();

        $response->assertJsonPath('data.date', '2026-12-31');
        $response->assertJsonPath('data.comment', 'PUT更新テスト');

        $this->assertDatabaseHas('attendances', [
            'id' => $attendance->id,
            'work_date' => '2026-12-31',
            'clock_in' => '10:00:00',
            'clock_out' => '19:00:00',
            'note' => 'PUT更新テスト',
        ]);
    }

    /**
     * 一般ユーザーは他人の勤怠を更新できない
     */
    public function test_user_cannot_update_other_users_attendance(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        Sanctum::actingAs($user);

        $attendance = \App\Models\Attendance::factory()->create([
            'user_id' => $otherUser->id,
            'work_date' => '2026-12-30',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
            'note' => '更新前',
        ]);

        $response = $this->patchJson(
            "/api/v1/attendance-records/{$attendance->id}",
            [
                'clock_out' => '20:00:00',
                'comment' => '不正な更新テスト',
            ]
        );

        // 403エラーになることを確認
        $response->assertStatus(403);

        $response->assertJson([
            'error' => 'この操作を実行する権限がありません。',
        ]);

        // データが変更されていないことを確認
        $this->assertDatabaseHas('attendances', [
            'id' => $attendance->id,
            'clock_out' => '18:00',
            'note' => '更新前',
        ]);
    }

    /**
     * 認証済みユーザーは自分の勤怠を削除できる
     */
    public function test_authenticated_user_can_delete_own_attendance(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $attendance = \App\Models\Attendance::factory()->create([
            'user_id' => $user->id,
            'work_date' => '2026-12-30',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);

        $response = $this->deleteJson(
            "/api/v1/attendance-records/{$attendance->id}"
        );

        // 削除成功時は204
        $response->assertStatus(204);

        // データベースから削除されていることを確認
        $this->assertDatabaseMissing('attendances', [
            'id' => $attendance->id,
        ]);
    }

    /**
     * 一般ユーザーは他人の勤怠を削除できない
     */
    public function test_user_cannot_delete_other_users_attendance(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        Sanctum::actingAs($user);

        $attendance = \App\Models\Attendance::factory()->create([
            'user_id' => $otherUser->id,
            'work_date' => '2026-12-30',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);

        $response = $this->deleteJson(
            "/api/v1/attendance-records/{$attendance->id}"
        );

        // 他人の勤怠は削除できない
        $response->assertStatus(403);

        $response->assertJson([
            'error' => 'この操作を実行する権限がありません。',
        ]);

        // データベースに残っていることを確認
        $this->assertDatabaseHas('attendances', [
            'id' => $attendance->id,
            'user_id' => $otherUser->id,
        ]);
    }

    /**
     * GET一覧APIでユーザーIDによる絞り込みができる
     */
    public function test_can_filter_attendance_records_by_user_id(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $attendanceA = \App\Models\Attendance::factory()->create([
            'user_id' => $userA->id,
            'work_date' => '2026-12-29',
        ]);

        \App\Models\Attendance::factory()->create([
            'user_id' => $userB->id,
            'work_date' => '2026-12-30',
        ]);

        $response = $this->getJson(
            "/api/v1/attendance-records?user_id={$userA->id}"
        );

        $response->assertOk();

        $response->assertJsonCount(1, 'data');

        $response->assertJsonPath(
            'data.0.id',
            $attendanceA->id
        );

        $response->assertJsonPath(
            'data.0.user_id',
            $userA->id
        );
    }

    /**
     * GET一覧APIで日付による絞り込みができる
     */
    public function test_can_filter_attendance_records_by_date(): void
    {
        $user = User::factory()->create();

        $attendance = \App\Models\Attendance::factory()->create([
            'user_id' => $user->id,
            'work_date' => '2026-12-29',
        ]);

        \App\Models\Attendance::factory()->create([
            'user_id' => $user->id,
            'work_date' => '2026-12-30',
        ]);

        $response = $this->getJson(
            '/api/v1/attendance-records?date=2026-12-29'
        );

        $response->assertOk();

        $response->assertJsonCount(1, 'data');

        $response->assertJsonPath(
            'data.0.id',
            $attendance->id
        );

        $response->assertJsonPath(
            'data.0.date',
            '2026-12-29'
        );
    }

    /**
     * GET一覧APIで年月による絞り込みができる
     */
    public function test_can_filter_attendance_records_by_month(): void
    {
        $user = User::factory()->create();

        $attendance = \App\Models\Attendance::factory()->create([
            'user_id' => $user->id,
            'work_date' => '2026-12-29',
        ]);

        \App\Models\Attendance::factory()->create([
            'user_id' => $user->id,
            'work_date' => '2027-01-05',
        ]);

        $response = $this->getJson(
            '/api/v1/attendance-records?month=2026-12'
        );

        $response->assertOk();

        $response->assertJsonCount(1, 'data');

        $response->assertJsonPath(
            'data.0.id',
            $attendance->id
        );

        $response->assertJsonPath(
            'data.0.date',
            '2026-12-29'
        );
    }

    /**
     * GET一覧APIでページネーションができる
     */
    public function test_attendance_records_are_paginated(): void
    {
        $user = User::factory()->create();

        // 勤怠データを5件作成
        for ($day = 1; $day <= 5; $day++) {
            \App\Models\Attendance::factory()->create([
                'user_id' => $user->id,
                'work_date' => sprintf('2026-12-%02d', $day),
            ]);
        }

        // 1ページ2件で、2ページ目を取得
        $response = $this->getJson(
            '/api/v1/attendance-records?per_page=2&page=2'
        );

        $response->assertOk();

        // 2ページ目には2件ある
        $response->assertJsonCount(2, 'data');

        // ページネーション情報を確認
        $response->assertJsonPath('meta.current_page', 2);
        $response->assertJsonPath('meta.per_page', 2);
        $response->assertJsonPath('meta.total', 5);
        $response->assertJsonPath('meta.last_page', 3);
    }

    /**
     * POST APIで不正な入力値を送信すると422になる
     */
    public function test_store_attendance_validation_error(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/attendance-records', [
            'user_id' => $user->id,
            'date' => 'invalid-date',
            'clock_in' => 'invalid-time',
            'clock_out' => 'invalid-time',
            'comment' => 'バリデーションテスト',
        ]);

        $response->assertStatus(422);

        $response->assertJsonValidationErrors([
            'date',
            'clock_in',
            'clock_out',
        ]);
    }

        /**
         * PATCH APIで不正な入力値を送信すると422になる
         */
        public function test_update_attendance_validation_error(): void
        {
            $user = User::factory()->create();

            Sanctum::actingAs($user);

            $attendance = \App\Models\Attendance::factory()->create([
                'user_id' => $user->id,
                'work_date' => '2026-12-30',
                'clock_in' => '09:00',
                'clock_out' => '18:00',
            ]);

            $response = $this->patchJson(
                "/api/v1/attendance-records/{$attendance->id}",
                [
                    'clock_in' => 'invalid-time',
                    'clock_out' => 'invalid-time',
                ]
            );

            $response->assertStatus(422);

            $response->assertJsonValidationErrors([
                'clock_in',
                'clock_out',
            ]);

            // 不正な値が保存されていないことを確認
            $this->assertDatabaseHas('attendances', [
                'id' => $attendance->id,
                'clock_in' => '09:00',
                'clock_out' => '18:00',
            ]);
        }

    /**
     * 存在しない勤怠IDを指定すると404になる
     */
    public function test_show_nonexistent_attendance_returns_404(): void
    {
        $response = $this->getJson(
            '/api/v1/attendance-records/999999'
        );

        $response->assertStatus(404);

        $response->assertJson([
            'error' => '勤怠情報が見つかりませんでした。',
        ]);
    }

    /**
     * 存在しない勤怠IDはPATCH更新できない
     */
    public function test_patch_nonexistent_attendance_returns_404(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $response = $this->patchJson(
            '/api/v1/attendance-records/999999',
            [
                'clock_out' => '19:00',
            ]
        );

        $response->assertStatus(404);

        $response->assertJson([
            'error' => '勤怠情報が見つかりませんでした。',
        ]);
    }

    /**
     * 存在しない勤怠IDは削除できない
     */
    public function test_delete_nonexistent_attendance_returns_404(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $response = $this->deleteJson(
            '/api/v1/attendance-records/999999'
        );

        $response->assertStatus(404);

        $response->assertJson([
            'error' => '勤怠情報が見つかりませんでした。',
        ]);
    }

    /**
     * 未認証ユーザーはPUT更新できない
     */
    public function test_guest_cannot_put_attendance(): void
    {
        $response = $this->putJson(
            '/api/v1/attendance-records/999999',
            [
                'clock_out' => '19:00',
            ]
        );

        $response->assertStatus(401);
    }

    /**
     * 未認証ユーザーはPATCH更新できない
     */
    public function test_guest_cannot_patch_attendance(): void
    {
        $response = $this->patchJson(
            '/api/v1/attendance-records/999999',
            [
                'clock_out' => '19:00',
            ]
        );

        $response->assertStatus(401);
    }

    /**
     * 未認証ユーザーはDELETEできない
     */
    public function test_guest_cannot_delete_attendance(): void
    {
        $response = $this->deleteJson(
            '/api/v1/attendance-records/999999'
        );

        $response->assertStatus(401);
    }

    /**
     * 出勤時刻が退勤時刻以降になるPATCH更新は422エラー
     */
    public function test_patch_rejects_invalid_work_time(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $attendance = \App\Models\Attendance::factory()->create([
            'user_id' => $user->id,
            'work_date' => '2026-12-30',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);

        // 出勤時刻だけを20:00に変更しようとする
        $response = $this->patchJson(
            "/api/v1/attendance-records/{$attendance->id}",
            [
                'clock_in' => '20:00:00',
            ]
        );

        // 422エラーになることを確認
        $response->assertStatus(422);

        $response->assertJsonValidationErrors([
            'clock_out',
        ]);

        // 元の時刻が変更されていないことを確認
        $this->assertDatabaseHas('attendances', [
            'id' => $attendance->id,
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);
    }

    /**
     * 出勤時刻が退勤時刻以降になるPUT更新は422エラー
     */
    public function test_put_rejects_invalid_work_time(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $attendance = \App\Models\Attendance::factory()->create([
            'user_id' => $user->id,
            'work_date' => '2026-12-30',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);

        $response = $this->putJson(
            "/api/v1/attendance-records/{$attendance->id}",
            [
                'date' => '2026-12-30',
                'clock_in' => '20:00',
                'clock_out' => '18:00',
            ]
        );

        $response->assertStatus(422);

        $response->assertJsonValidationErrors([
            'clock_out',
        ]);

        $this->assertDatabaseHas('attendances', [
            'id' => $attendance->id,
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);
    }

    /**
     * 同じユーザーは同じ日付の勤怠を重複登録できない
     */
    public function test_store_rejects_duplicate_attendance_date(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        // 既存の勤怠を作成
        \App\Models\Attendance::factory()->create([
            'user_id' => $user->id,
            'work_date' => '2026-12-30',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        // 同じ日付でPOST
        $response = $this->postJson('/api/v1/attendance-records', [
            'date' => '2026-12-30',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        // 422エラー
        $response->assertStatus(422);

        // 指定された日本語メッセージ
        $response->assertJsonValidationErrors(['date']);

        $response->assertJsonPath(
            'errors.date.0',
            'この日付の勤怠は既に登録されています。'
        );

        // 重複登録されていないことを確認
        $this->assertDatabaseCount('attendances', 1);
    }

    /**
     * POSTで必須項目が未入力の場合は日本語エラーを返す
     */
    public function test_store_requires_date_and_clock_in(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        // dateとclock_inを送信しない
        $response = $this->postJson('/api/v1/attendance-records', [
            'comment' => '必須項目テスト',
        ]);

        $response->assertStatus(422);

        $response->assertJsonPath(
            'errors.date.0',
            '勤怠日は必須です。'
        );

        $response->assertJsonPath(
            'errors.clock_in.0',
            '出勤時刻は必須です。'
        );

        // 不正な勤怠が登録されていないことを確認
        $this->assertDatabaseCount('attendances', 0);
    }

    /**
     * POSTで時刻形式が不正な場合は日本語エラーを返す
     */
    public function test_store_rejects_invalid_time_format(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/attendance-records', [
            'date' => '2026-12-30',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);

        $response->assertStatus(422);

        $response->assertJsonPath(
            'errors.clock_in.0',
            '出勤時刻は HH:MM:SS 形式で指定してください。'
        );

        $response->assertJsonPath(
            'errors.clock_out.0',
            '退勤時刻は HH:MM:SS 形式で指定してください。'
        );

        $this->assertDatabaseCount('attendances', 0);
    }

    /**
     * POSTで備考が255文字を超えると422エラー
     */
    public function test_store_rejects_comment_over_255_characters(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/attendance-records', [
            'date' => '2026-12-30',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => str_repeat('あ', 256),
        ]);

        $response->assertStatus(422);

        $response->assertJsonPath(
            'errors.comment.0',
            '備考は 255 文字以内で入力してください。'
        );

        $this->assertDatabaseCount('attendances', 0);
    }

    /**
     * POSTで退勤時刻が出勤時刻より前の場合は422エラー
     */
    public function test_store_rejects_clock_out_before_clock_in(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/attendance-records', [
            'date' => '2026-12-30',
            'clock_in' => '18:00:00',
            'clock_out' => '09:00:00',
        ]);

        $response->assertStatus(422);

        $response->assertJsonPath(
            'errors.clock_out.0',
            '退勤時刻は出勤時刻より後の時刻を指定してください。'
        );

        $this->assertDatabaseCount('attendances', 0);
    }

    /**
     * PUT/PATCHで同じユーザーの別の勤怠と日付が重複すると422エラー
     */
    public function test_update_rejects_duplicate_attendance_date(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        // 既存の勤怠
        \App\Models\Attendance::factory()->create([
            'user_id' => $user->id,
            'work_date' => '2026-12-29',
        ]);

        // 更新対象の勤怠
        $attendance = \App\Models\Attendance::factory()->create([
            'user_id' => $user->id,
            'work_date' => '2026-12-30',
        ]);

        // 別の勤怠と同じ日付へ変更
        $response = $this->patchJson(
            "/api/v1/attendance-records/{$attendance->id}",
            [
                'date' => '2026-12-29',
            ]
        );

        $response->assertStatus(422);

        $response->assertJsonPath(
            'errors.date.0',
            'この日付の勤怠は既に登録されています。'
        );

        // 更新対象の日付が変更されていないことを確認
        $this->assertDatabaseHas('attendances', [
            'id' => $attendance->id,
            'work_date' => '2026-12-30',
        ]);
    }

    /**
     * 更新対象自身の日付は重複扱いにしない
     */
    public function test_update_allows_own_existing_date(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $attendance = \App\Models\Attendance::factory()->create([
            'user_id' => $user->id,
            'work_date' => '2026-12-30',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        // 日付は変更せず、備考だけ更新する
        $response = $this->patchJson(
            "/api/v1/attendance-records/{$attendance->id}",
            [
                'date' => '2026-12-30',
                'comment' => '日付変更なし',
            ]
        );

        $response->assertStatus(200);

        $response->assertJsonPath(
            'data.date',
            '2026-12-30'
        );

        $this->assertDatabaseHas('attendances', [
            'id' => $attendance->id,
            'work_date' => '2026-12-30',
            'note' => '日付変更なし',
        ]);
    }

    /**
     * PATCHで出勤時刻の形式が不正な場合は日本語エラーを返す
     */
    public function test_update_rejects_invalid_clock_in_format(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $attendance = \App\Models\Attendance::factory()->create([
            'user_id' => $user->id,
            'work_date' => '2026-12-30',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $response = $this->patchJson(
            "/api/v1/attendance-records/{$attendance->id}",
            [
                'clock_in' => '09:00',
            ]
        );

        $response->assertStatus(422);

        $response->assertJsonPath(
            'errors.clock_in.0',
            '出勤時刻は HH:MM:SS 形式で指定してください。'
        );

        // 元の時刻が変更されていないことを確認
        $this->assertDatabaseHas('attendances', [
            'id' => $attendance->id,
            'clock_in' => '09:00:00',
        ]);
    }

    /**
     * PATCHで退勤時刻が出勤時刻より前の場合は指定の日本語エラーを返す
     */
    public function test_update_rejects_clock_out_before_clock_in(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $attendance = \App\Models\Attendance::factory()->create([
            'user_id' => $user->id,
            'work_date' => '2026-12-30',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        // 退勤時刻だけを08:00に変更しようとする
        $response = $this->patchJson(
            "/api/v1/attendance-records/{$attendance->id}",
            [
                'clock_out' => '08:00:00',
            ]
        );

        $response->assertStatus(422);

        $response->assertJsonPath(
            'errors.clock_out.0',
            '退勤時刻は出勤時刻より後の時刻を指定してください。'
        );

        // 不正な更新が保存されていないことを確認
        $this->assertDatabaseHas('attendances', [
            'id' => $attendance->id,
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
    }

    /**
     * GET一覧APIでユーザー名が返る
     */
    public function test_index_returns_user_name(): void
    {
        $user = User::factory()->create([
            'name' => 'テストユーザー',
        ]);

        \App\Models\Attendance::factory()->create([
            'user_id' => $user->id,
            'work_date' => '2026-12-30',
        ]);

        $response = $this->getJson('/api/v1/attendance-records');

        $response->assertOk();

        $response->assertJsonPath(
            'data.0.user_name',
            'テストユーザー'
        );
    }

    /**
     * GET一覧では休憩詳細を省略し、GET詳細では表示する
     */
    public function test_breaks_are_only_included_in_show_response(): void
    {
        $user = User::factory()->create();

        $attendance = \App\Models\Attendance::factory()->create([
            'user_id' => $user->id,
            'work_date' => '2026-12-30',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        // GET一覧
        $indexResponse = $this->getJson('/api/v1/attendance-records');

        $indexResponse->assertOk();

        // 一覧には休憩詳細を含めない
        $indexResponse->assertJsonMissingPath('data.0.breaks');

        // GET詳細
        $showResponse = $this->getJson(
            "/api/v1/attendance-records/{$attendance->id}"
        );

        $showResponse->assertOk();

        // 詳細には休憩情報の配列を含める
        $showResponse->assertJsonStructure([
            'data' => [
                'breaks',
            ],
        ]);
    }

    /**
     * 管理者は他のユーザーの勤怠を更新できる
     */
    public function test_admin_can_update_other_users_attendance(): void
    {
        // 管理者ユーザー
        $admin = User::factory()->create([
            'role' => 1,
        ]);

        // 一般ユーザー
        $user = User::factory()->create([
            'role' => 0,
        ]);

        Sanctum::actingAs($admin);

        $attendance = \App\Models\Attendance::factory()->create([
            'user_id' => $user->id,
            'work_date' => '2026-12-30',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $response = $this->putJson(
            "/api/v1/attendance-records/{$attendance->id}",
            [
                'clock_out' => '19:00:00',
                'comment' => '管理者による更新',
            ]
        );

        $response->assertStatus(200);

        $response->assertJsonPath(
            'data.comment',
            '管理者による更新'
        );

        $this->assertDatabaseHas('attendances', [
            'id' => $attendance->id,
            'clock_out' => '19:00:00',
            'note' => '管理者による更新',
        ]);
    }

    /**
     * 管理者は他のユーザーの勤怠を削除できる
     */
    public function test_admin_can_delete_other_users_attendance(): void
    {
        // 管理者ユーザー
        $admin = User::factory()->create([
            'role' => 1,
        ]);

        // 一般ユーザー
        $user = User::factory()->create([
            'role' => 0,
        ]);

        Sanctum::actingAs($admin);

        $attendance = \App\Models\Attendance::factory()->create([
            'user_id' => $user->id,
            'work_date' => '2026-12-30',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $response = $this->deleteJson(
            "/api/v1/attendance-records/{$attendance->id}"
        );

        // 削除成功
        $response->assertStatus(204);

        // データベースから削除されている
        $this->assertDatabaseMissing('attendances', [
            'id' => $attendance->id,
        ]);
    }

    /**
     * GET一覧で取得件数が100を超える場合は422エラー
     */
    public function test_index_rejects_per_page_over_100(): void
    {
        $response = $this->getJson(
            '/api/v1/attendance-records?per_page=101'
        );

        $response->assertStatus(422);

        $response->assertJsonPath(
            'errors.per_page.0',
            '取得件数は100以下で指定してください。'
        );
    }

    /**
     * GET詳細APIで休憩情報と修正申請情報を取得できる
     */
    public function test_show_returns_breaks_and_applications(): void
    {
        $user = User::factory()->create();

        $attendance = \App\Models\Attendance::factory()->create([
            'user_id' => $user->id,
            'work_date' => '2026-12-30',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        // 休憩データ
        $break = \App\Models\BreakTime::factory()->create([
            'attendance_id' => $attendance->id,
            'break_start' => '12:00:00',
            'break_end' => '13:00:00',
        ]);

        // 修正申請データ
        $application = \App\Models\AttendanceRequest::factory()->create([
            'attendance_id' => $attendance->id,
            'note' => '修正申請テスト',
            'status' => 0,
        ]);

        $response = $this->getJson(
            "/api/v1/attendance-records/{$attendance->id}"
        );

        $response->assertOk();

        // ユーザー情報
        $response->assertJsonPath('data.user.id', $user->id);

        // 休憩情報
        $response->assertJsonPath('data.breaks.0.id', $break->id);
        $response->assertJsonPath('data.breaks.0.break_in', '12:00:00');
        $response->assertJsonPath('data.breaks.0.break_out', '13:00:00');

        // 修正申請情報
        $response->assertJsonPath('data.applications.0.id', $application->id);
        $response->assertJsonPath('data.applications.0.status', 0);
        $response->assertJsonPath(
            'data.applications.0.comment',
            '修正申請テスト'
        );
    }

    /**
     * GET一覧APIで必要なレスポンス項目が返る
     */
    public function test_index_returns_required_fields(): void
    {
        $user = User::factory()->create([
            'name' => 'テストユーザー',
        ]);

        \App\Models\Attendance::factory()->create([
            'user_id' => $user->id,
            'work_date' => '2026-12-30',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'note' => '一覧項目テスト',
        ]);

        $response = $this->getJson('/api/v1/attendance-records');

        $response->assertOk();

        $response->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'user_id',
                    'user_name',
                    'date',
                    'clock_in',
                    'clock_out',
                    'total_time',
                    'total_break_time',
                    'comment',
                ],
            ],
            'meta' => [
                'current_page',
                'last_page',
                'per_page',
                'total',
            ],
        ]);
    }
}
