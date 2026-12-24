<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRequest;
use Carbon\Carbon;
use App\Models\BreakTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class AdminAttendanceRequestController extends Controller
{
    /**
     * 指定された勤怠修正申請の詳細画面を表示する。
     *
     * @param int $attendance_correct_request_id
     * @return View
     */
    public function show(int $attendance_correct_request_id): View
    {
        $request = AttendanceRequest::with(
            'attendance.user',
            'attendanceRequestBreaks'
        )
        ->findOrFail(
            $attendance_correct_request_id
        );

        $user = $request->attendance->user;

        $application = (object)[

            'id' => $request->id,

            'new_date' => Carbon::parse(
                $request->attendance->work_date
            ),

            'new_clock_in' => $request->requested_clock_in
                ? Carbon::parse($request->requested_clock_in)->format('H:i')
                : '',

            'new_clock_out' => $request->requested_clock_out
                ? Carbon::parse($request->requested_clock_out)->format('H:i')
                : '',

            'comment' =>
                $request->note,

            'approval_status' =>
                $request->status == 0
                ? '承認待ち'
                : '承認済み',

            'proposalBreaks' =>
                $request->attendanceRequestBreaks
                    ->map(function ($break) {

                        return (object)[
                            'break_in' => $break->requested_break_start
                                ? Carbon::parse($break->requested_break_start)->format('H:i')
                                : '',

                            'break_out' => $break->requested_break_end
                                ? Carbon::parse($break->requested_break_end)->format('H:i')
                                : '',
                        ];
                    }),
        ];

        return view(
            'admin.admin-application-detail',
            compact(
                'application',
                'user'
            )
        );
    }

    /**
     * 勤怠修正申請を承認し、勤怠データに反映する。
     *
     * @param int $attendance_correct_request_id
     * @return RedirectResponse
     */
    public function update(
        int $attendance_correct_request_id
    ): RedirectResponse
    {
        // 修正申請を取得
        $attendanceRequest =
            AttendanceRequest::with([
                'attendance',
                'attendanceRequestBreaks'
            ])->findOrFail(
                $attendance_correct_request_id
            );

        // 修正対象の勤怠情報
        $attendance = $attendanceRequest->attendance;

        // 勤怠・休憩・承認状態をまとめて更新
        DB::transaction(function () use (
            $attendanceRequest,
            $attendance
        ) {

            // ① 出勤・退勤・備考を更新
            $attendance->update([
                'clock_in' =>
                    $attendanceRequest->requested_clock_in,

                'clock_out' =>
                    $attendanceRequest->requested_clock_out,

                'note' =>
                    $attendanceRequest->note,
            ]);


            // ② 既存の休憩情報を取得
            $existingBreaks = BreakTime::where(
                'attendance_id',
                $attendance->id
            )
            ->orderBy('id')
            ->get();


            // ③ 申請された休憩情報を取得
            $requestedBreaks =
                $attendanceRequest->attendanceRequestBreaks
                    ->sortBy('id')
                    ->values();


            // ④ 休憩時間を更新・追加
            foreach ($requestedBreaks as $index => $requestedBreak) {

                // 既存の休憩がある場合
                if (isset($existingBreaks[$index])) {

                    $break = $existingBreaks[$index];

                } else {

                    // 新しい休憩を作成
                    $break = new BreakTime();

                    $break->attendance_id = $attendance->id;
                }

                // 休憩開始・終了時間を反映
                $break->break_start =
                    $requestedBreak->requested_break_start;

                $break->break_end =
                    $requestedBreak->requested_break_end;

                $break->save();
            }


            // ⑤ 承認済みに変更
            $attendanceRequest->update([
                'status' => 1,
            ]);
        });


        // ⑥ 修正申請一覧へ戻る
        return redirect(
            '/stamp_correction_request/list'
        );
    }

}
