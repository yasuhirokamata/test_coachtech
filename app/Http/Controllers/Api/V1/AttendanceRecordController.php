<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Attendance;
use App\Http\Requests\Api\V1\IndexAttendanceRecordRequest;
use App\Http\Resources\AttendanceRecordResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use App\Http\Requests\Api\V1\StoreAttendanceRecordRequest;
use App\Http\Requests\Api\V1\UpdateAttendanceRecordRequest;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\JsonResponse;

class AttendanceRecordController extends Controller
{
    /**
     * 勤怠一覧を取得する。
     *
     * @param IndexAttendanceRecordRequest $request
     * @return AnonymousResourceCollection
     */
    public function index(
        IndexAttendanceRecordRequest $request
    ): AnonymousResourceCollection {
        $validated = $request->validated();

        $perPage = (int) ($validated['per_page'] ?? 20);

        $query = Attendance::with(['user', 'breaks']);

        // ユーザーIDで絞り込み
        $query->when(
            isset($validated['user_id']),
            function ($query) use ($validated) {
                $query->where(
                    'user_id',
                    $validated['user_id']
                );
            }
        );

        // 日付で絞り込み
        $query->when(
            isset($validated['date']),
            function ($query) use ($validated) {
                $query->where(
                    'work_date',
                    $validated['date']
                );
            }
        );

        // 年月で絞り込み
        $query->when(
            isset($validated['month']),
            function ($query) use ($validated) {
                $query->whereYear(
                    'work_date',
                    substr($validated['month'], 0, 4)
                )->whereMonth(
                    'work_date',
                    substr($validated['month'], 5, 2)
                );
            }
        );

        // 新しい日付順に取得
        $attendances = $query
            ->orderByDesc('work_date')
            ->paginate($perPage);

        return AttendanceRecordResource::collection(
            $attendances
        );
    }

    /**
     * 指定された勤怠の詳細情報を取得する。
     *
     * @param int $attendanceRecord 勤怠ID
     * @return AttendanceRecordResource 勤怠詳細情報
     */
    public function show(int $attendanceRecord): AttendanceRecordResource
    {
        $attendance = Attendance::with([
            'user',
            'breaks',
            'attendanceRequests',
        ])->findOrFail($attendanceRecord);

        return new AttendanceRecordResource($attendance);
    }

    /**
     * 認証ユーザーの勤怠データを登録する。
     *
     * @param StoreAttendanceRecordRequest $request 登録データ
     * @return AttendanceRecordResource 登録した勤怠情報
     */
    public function store(StoreAttendanceRecordRequest $request): AttendanceRecordResource
    {
        $validated = $request->validated();

        $attendance = Attendance::create([
            'user_id' => $request->user()->id,
            'work_date' => $validated['date'],
            'clock_in' => $validated['clock_in'],
            'clock_out' => $validated['clock_out'] ?? null,
            'note' => $validated['comment'] ?? null,
            'status' => 0,
        ]);

        $attendance->load(['user', 'breaks']);

        return new AttendanceRecordResource($attendance);
    }

    /**
     * 指定された勤怠データを更新する。
     *
     * @param UpdateAttendanceRecordRequest $request 更新データ
     * @param int $attendanceRecord 勤怠ID
     * @return AttendanceRecordResource 更新後の勤怠情報
     */
    public function update(
        UpdateAttendanceRecordRequest $request,
        int $attendanceRecord
    ): AttendanceRecordResource {
        $attendance = Attendance::findOrFail($attendanceRecord);

        $this->authorize('update', $attendance);

        $validated = $request->validated();

        // 更新後の出勤・退勤時刻を取得
        $clockIn = array_key_exists('clock_in', $validated)
            ? $validated['clock_in']
            : $attendance->clock_in;

        $clockOut = array_key_exists('clock_out', $validated)
            ? $validated['clock_out']
            : $attendance->clock_out;

        // 出勤時刻が退勤時刻以降の場合は422エラー
        if (
            $clockIn !== null &&
            $clockOut !== null &&
            $clockIn >= $clockOut
        ) {
            throw ValidationException::withMessages([
                'clock_out' => '退勤時刻は出勤時刻より後の時刻を指定してください。',
            ]);
        }

        $changes = [];

        if (array_key_exists('date', $validated)) {
            $changes['work_date'] = $validated['date'];
        }

        if (array_key_exists('clock_in', $validated)) {
            $changes['clock_in'] = $validated['clock_in'];
        }

        if (array_key_exists('clock_out', $validated)) {
            $changes['clock_out'] = $validated['clock_out'];
        }

        if (array_key_exists('comment', $validated)) {
            $changes['note'] = $validated['comment'];
        }

        $attendance->update($changes);

        $attendance->load(['user', 'breaks', 'attendanceRequests']);

        return new AttendanceRecordResource($attendance);
    }

    /**
     * 指定された勤怠データを削除する。
     *
     * @param Request $request リクエスト
     * @param int $attendanceRecord 勤怠ID
     * @return JsonResponse 削除結果（204 No Content）
     */
    public function destroy(Request $request, int $attendanceRecord): JsonResponse
    {
        $attendance = Attendance::findOrFail($attendanceRecord);

        $this->authorize('delete', $attendance);

        $attendance->delete();

        return response()->json(null, 204);
    }
}
