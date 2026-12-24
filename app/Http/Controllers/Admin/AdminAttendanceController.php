<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use App\Models\User;
use App\Models\Attendance;
use Illuminate\Http\Request;
use App\Models\BreakTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class AdminAttendanceController extends Controller
{
    /**
     * 指定日の一般ユーザーの勤怠一覧を表示する。
     *
     * @param Request $request
     * @return View
     */
    public function index(Request $request): View
    {
        $date = $request->date
            ? Carbon::parse($request->date)
            : Carbon::today();

        $previousDay = $date->copy()
            ->subDay()
            ->format('Y-m-d');

        $nextDay = $date->copy()
            ->addDay()
            ->format('Y-m-d');

        $users = User::where('role', 0)->get();

        $attendanceRecords = Attendance::with('breaks')
            ->whereDate(
                'work_date',
                $date->format('Y-m-d')
            )
            ->get();

        foreach ($attendanceRecords as $attendance) {

            // 出勤時刻を分単位で表示
            $attendance->clock_in = $attendance->clock_in
                ? Carbon::parse($attendance->clock_in)->format('H:i')
                : null;

            // 退勤時刻を分単位で表示
            $attendance->clock_out = $attendance->clock_out
                ? Carbon::parse($attendance->clock_out)->format('H:i')
                : null;

            $totalBreakMinutes = 0;

            foreach ($attendance->breaks as $break) {

                if (
                    $break->break_start &&
                    $break->break_end
                ) {

                    $start = Carbon::parse(
                        $break->break_start
                    );

                    $end = Carbon::parse(
                        $break->break_end
                    );

                    $totalBreakMinutes +=
                        $end->diffInMinutes($start);
                }
            }

            $attendance->total_break_time =
                sprintf(
                    '%d:%02d',
                    floor($totalBreakMinutes / 60),
                    $totalBreakMinutes % 60
                );

            $attendance->total_time = '';

            if (
                $attendance->clock_in &&
                $attendance->clock_out
            ) {

                $workMinutes =
                    Carbon::parse(
                        $attendance->clock_out
                    )->diffInMinutes(
                        Carbon::parse(
                            $attendance->clock_in
                        )
                    ) - $totalBreakMinutes;

                $attendance->total_time =
                    sprintf(
                        '%d:%02d',
                        floor($workMinutes / 60),
                        $workMinutes % 60
                    );
            }
        }

        return view(
            'admin.admin-attendance-list',
            compact(
                'date',
                'previousDay',
                'nextDay',
                'users',
                'attendanceRecords'
            )
        );
    }

    /**
     * 指定された勤怠の詳細画面を表示する。
     *
     * @param int $attendance_id
     * @return View
     */
    public function show(int $attendance_id): View
    {
        $attendance = Attendance::with([
            'breaks' => function ($query) {
                $query->orderBy('id');
            }
        ])->findOrFail($attendance_id);

        $user = $attendance->user;

        $attendanceRecord = [

            'id' => $attendance->id,

            'year' => Carbon::parse(
                $attendance->work_date
            )->format('Y年'),

            'date' => Carbon::parse(
                $attendance->work_date
            )->format('n月j日'),

            'clock_in' => $attendance->clock_in
                ? Carbon::parse($attendance->clock_in)->format('H:i')
                : '',

            'clock_out' => $attendance->clock_out
                ? Carbon::parse($attendance->clock_out)->format('H:i')
                : '',

            'comment' => $attendance->note,

            'breaks' => [],
        ];

        foreach ($attendance->breaks as $break) {

            $attendanceRecord['breaks'][] = [

                'break_in' => $break->break_start
                    ? Carbon::parse($break->break_start)->format('H:i')
                    : '',

                'break_out' => $break->break_end
                    ? Carbon::parse($break->break_end)->format('H:i')
                    : '',

            ];
        }

        return view(
            'admin.admin-detail',
            compact(
                'user',
                'attendanceRecord'
            )
        );
    }

    /**
     * 管理者が指定された勤怠情報を修正する。
     *
     * @param Request $request
     * @param int $attendance_id
     * @return RedirectResponse
     */
    public function update(Request $request, int $attendance_id): RedirectResponse
    {
        // 管理者権限を確認
        abort_unless(
            auth()->check() &&
            (int) auth()->user()->role === 1,
            403
        );

        // ① 入力値のバリデーション
        $request->validate(
            [
                'new_clock_in' => [
                    'required',
                    'date_format:H:i,H:i:s',
                ],

                'new_clock_out' => [
                    'required',
                    'date_format:H:i,H:i:s',
                ],

                'new_break_in' => [
                    'sometimes',
                    'array',
                ],

                'new_break_out' => [
                    'sometimes',
                    'array',
                ],

                'new_break_in.*' => [
                    'nullable',
                    'date_format:H:i,H:i:s',
                ],

                'new_break_out.*' => [
                    'nullable',
                    'date_format:H:i,H:i:s',
                ],

                'comment' => [
                    'required',
                ],
            ],
            [
                'new_clock_in.required'
                    => '出勤時間もしくは退勤時間が不適切な値です',

                'new_clock_out.required'
                    => '出勤時間もしくは退勤時間が不適切な値です',

                'new_clock_in.date_format'
                    => '出勤時間もしくは退勤時間が不適切な値です',

                'new_clock_out.date_format'
                    => '出勤時間もしくは退勤時間が不適切な値です',

                'new_break_in.*.date_format'
                    => '休憩時間が不適切な値です',

                'new_break_out.*.date_format'
                    => '休憩時間もしくは退勤時間が不適切な値です',

                'comment.required'
                    => '備考を記入してください',
            ]
        );


        // ② 出勤・退勤時間の比較
        $clockIn = Carbon::parse($request->new_clock_in);
        $clockOut = Carbon::parse($request->new_clock_out);

        if ($clockIn->gte($clockOut)) {

            return back()
                ->withErrors([
                    'new_clock_in'
                        => '出勤時間もしくは退勤時間が不適切な値です',
                ])
                ->withInput();
        }


        // ③ 休憩時間のバリデーション
        foreach (
            $request->input('new_break_in', []) as $index => $breakIn
        ) {

            $breakOut =
                $request->input("new_break_out.$index");


            // 休憩開始が退勤より後の場合
            if (
                !empty($breakIn) &&
                Carbon::parse($breakIn)->gt($clockOut)
            ) {

                return back()
                    ->withErrors([
                        "new_break_in.$index"
                            => '休憩時間が不適切な値です',
                    ])
                    ->withInput();
            }


            // 休憩終了が退勤より後の場合
            if (
                !empty($breakOut) &&
                Carbon::parse($breakOut)->gt($clockOut)
            ) {

                return back()
                    ->withErrors([
                        "new_break_out.$index"
                            => '休憩時間もしくは退勤時間が不適切な値です',
                    ])
                    ->withInput();
            }


            // 片方だけ入力されている場合
            if (
                empty($breakIn) !== empty($breakOut)
            ) {

                return back()
                    ->withErrors([
                        "new_break_in.$index"
                            => '休憩時間が不適切な値です',
                    ])
                    ->withInput();
            }


            // 両方空欄なら次の休憩へ
            if (empty($breakIn) && empty($breakOut)) {
                continue;
            }


            $breakStart = Carbon::parse($breakIn);
            $breakEnd = Carbon::parse($breakOut);


            // 休憩開始が出勤より前の場合
            if ($breakStart->lt($clockIn)) {

                return back()
                    ->withErrors([
                        "new_break_in.$index"
                            => '休憩時間が不適切な値です',
                    ])
                    ->withInput();
            }


            // 休憩開始が休憩終了以降の場合
            if ($breakStart->gte($breakEnd)) {

                return back()
                    ->withErrors([
                        "new_break_in.$index"
                            => '休憩時間が不適切な値です',
                    ])
                    ->withInput();
            }
        }


        // ④ 勤怠データを取得
        $attendance = Attendance::findOrFail($attendance_id);


        // ⑤ 勤怠情報の保存
        DB::transaction(function () use ($request, $attendance) {

            // 出勤・退勤・備考を更新
            $attendance->clock_in = $request->new_clock_in;
            $attendance->clock_out = $request->new_clock_out;
            $attendance->note = $request->comment;

            $attendance->save();


            // 既存の休憩情報を取得
            $existingBreaks = BreakTime::where(
                'attendance_id',
                $attendance->id
            )
            ->orderBy('id')
            ->get();


            // 休憩時間を更新・追加
            foreach (
                $request->input('new_break_in', []) as $index => $breakIn
            ) {

                $breakOut =
                    $request->input("new_break_out.$index");


                // 両方空欄の場合はスキップ
                if (
                    empty($breakIn) ||
                    empty($breakOut)
                ) {
                    continue;
                }


                // 既存の休憩時間を更新
                if (isset($existingBreaks[$index])) {

                    $break = $existingBreaks[$index];

                } else {

                    // 新しい休憩時間を作成
                    $break = new BreakTime();

                    $break->attendance_id = $attendance->id;
                }


                $break->break_start = $breakIn;
                $break->break_end = $breakOut;

                $break->save();
            }
        });


        // ⑥ 更新後に管理者側一覧へ戻る
        return redirect('/admin/attendance/list');
    }

}