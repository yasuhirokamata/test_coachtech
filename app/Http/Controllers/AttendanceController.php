<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Models\Attendance;
use App\Models\BreakTime;
use App\Models\AttendanceRequest;
use App\Models\AttendanceRequestBreak;

class AttendanceController extends Controller
{
     /**
     * 当日の勤怠登録画面を表示する。
     *
     * @return View
     */
    public function index(): View
    {
        $user = Auth::user();

        $attendance = Attendance::where(
            'user_id',
            $user->id
        )
        ->whereDate(
            'work_date',
            Carbon::today()
        )
        ->latest()
        ->first();

        if (!$attendance) {

            $user->attendance_status = '勤務外';

        } elseif ($attendance->status == 1) {

            $user->attendance_status = '出勤中';

        } elseif ($attendance->status == 2) {

            $user->attendance_status = '休憩中';

        } elseif ($attendance->status == 3) {

            $user->attendance_status = '退勤済';
        }

        $formattedDate = Carbon::now()->isoFormat('YYYY年M月D日(ddd)');

        $formattedTime = Carbon::now()->format('H:i');

        return view(
            'user.attendance-register',
            compact(
                'user',
                'formattedDate',
                'formattedTime'
            )
        );
    }

        /**
         * 指定月の勤怠一覧画面を表示する。
         *
         * @param Request $request
         * @return View
         */
        public function list(Request $request): View
        {
            $date = $request->date
                ? Carbon::parse($request->date)
                : Carbon::today();

            $previousMonth = $date
                ->copy()
                ->subMonth()
                ->format('Y-m');

            $nextMonth = $date
                ->copy()
                ->addMonth()
                ->format('Y-m');

            $attendances = Attendance::with('breaks')
                ->where('user_id', Auth::id())
                ->whereYear('work_date', $date->year)
                ->whereMonth('work_date', $date->month)
                ->orderBy('work_date')
                ->get();

            $attendancesByDate = $attendances->groupBy(function ($attendance) {
                return Carbon::parse($attendance->work_date)->format('Y-m-d');
            });

            $formattedAttendanceRecords = [];

            $startOfMonth = $date->copy()->startOfMonth();
            $endOfMonth = $date->copy()->endOfMonth();

            for (
                $day = $startOfMonth->copy();
                $day->lte($endOfMonth);
                $day->addDay()
            ) {

                $attendance = $attendancesByDate
                    ->get($day->format('Y-m-d'))
                    ?->first();

                // 勤怠が存在しない日
                if (!$attendance) {

                    $formattedAttendanceRecords[] = [
                        'id' => null,
                        'date' => $day->format('m/d'),
                        'clock_in' => '',
                        'clock_out' => '',
                        'total_break_time' => '',
                        'total_time' => '',
                    ];

                    continue;
                }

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

                $totalBreakTime = sprintf(
                    '%d:%02d',
                    floor($totalBreakMinutes / 60),
                    $totalBreakMinutes % 60
                );

                $totalWorkTime = '';

                if (
                    $attendance->clock_in &&
                    $attendance->clock_out
                ) {

                    $clockIn = Carbon::parse(
                        $attendance->clock_in
                    );

                    $clockOut = Carbon::parse(
                        $attendance->clock_out
                    );

                    $workMinutes =
                        $clockOut->diffInMinutes($clockIn)
                        - $totalBreakMinutes;

                    $totalWorkTime = sprintf(
                        '%d:%02d',
                        floor($workMinutes / 60),
                        $workMinutes % 60
                    );
                }

                $formattedAttendanceRecords[] = [
                    'id' => $attendance->id,
                    'date' => $day->format('m/d'),

                    'clock_in' => $attendance->clock_in
                        ? Carbon::parse($attendance->clock_in)->format('H:i')
                        : '',

                    'clock_out' => $attendance->clock_out
                        ? Carbon::parse($attendance->clock_out)->format('H:i')
                        : '',

                    'total_break_time' => $totalBreakTime,
                    'total_time' => $totalWorkTime,
                ];
            }

            return view(
                'user.user-attendance-list',
                compact(
                    'date',
                    'previousMonth',
                    'nextMonth',
                    'formattedAttendanceRecords'
                )
            );
        }

    /**
     * 出勤・退勤・休憩の操作を登録する。
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function store(Request $request): RedirectResponse
    {
        $today = Carbon::today();

        $attendance = Attendance::where(
            'user_id',
            Auth::id()
        )
        ->whereDate('work_date', $today)
        ->latest()
        ->first();

        switch ($request->action) {

            case 'clock_in':

                // 当日の勤怠がすでに存在する場合
                if ($attendance) {
                    return redirect('/attendance');
                }

                // 当日の勤怠がない場合のみ登録
                Attendance::create([
                    'user_id' => Auth::id(),
                    'work_date' => $today,
                    'clock_in' => now()->format('H:i:s'),
                    'status' => 1,
                ]);

                break;

            case 'break_in':

                BreakTime::create([
                    'attendance_id' => $attendance->id,
                    'break_start'   => now()->format('H:i:s'),
                ]);

                $attendance->update([
                    'status' => 2,
                ]);

                break;

            case 'break_out':

                $break = BreakTime::where(
                    'attendance_id',
                    $attendance->id
                )
                ->whereNull('break_end')
                ->latest()
                ->first();

                if ($break) {
                    $break->update([
                        'break_end' => now()->format('H:i:s'),
                    ]);
                }

                $attendance->update([
                    'status' => 1,
                ]);

                break;

            case 'clock_out':

                $attendance->update([
                    'clock_out' => now()->format('H:i:s'),
                    'status' => 3,
                ]);

                break;
        }

        return redirect('/attendance');
    }

        /**
         * 指定された勤怠の詳細画面を表示する。
         *
         * @param int $attendance_id
         * @return View
         */
        public function show(int $attendance_id): View
        {
            $attendance = Attendance::with('breaks')
                ->findOrFail($attendance_id);

            $user = $attendance->user;

            $application =
                AttendanceRequest::where(
                    'attendance_id',
                    $attendance_id
                )
                ->where('status', 0)
                ->latest()
                ->first();

            $data = [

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

                'application' => $application,

                'breaks' => [],
            ];

            foreach ($attendance->breaks as $break) {

                $data['breaks'][] = [

                    'break_in' => $break->break_start
                        ? Carbon::parse($break->break_start)->format('H:i')
                        : '',

                    'break_out' => $break->break_end
                        ? Carbon::parse($break->break_end)->format('H:i')
                        : '',

                ];
            }

            return view(
                'user.user-detail',
                compact(
                    'user',
                    'data'
                )
            );
        }

        /**
         * 勤怠修正申請を登録する。
         *
         * @param Request $request
         * @param int $attendance_id
         * @return RedirectResponse
         */
        public function update(
            Request $request,
            int $attendance_id
        ): RedirectResponse
        {
            $request->validate(
                [
                    'new_clock_in' => [
                        'required',
                        'before:new_clock_out',
                    ],

                    'new_clock_out' => [
                        'required',
                    ],

                    'comment' => [
                        'required',
                    ],
                ],
                [
                    'new_clock_in.before'
                        => '出勤時間が不適切な値です',

                    'comment.required'
                        => '備考を記入してください',
                ]
            );

            foreach ($request->input('new_break_in', []) as $index => $breakIn) {

                $breakOut =
                    $request->new_break_out[$index] ?? null;

                if (
                    !empty($breakIn) &&
                    !empty($request->new_clock_out) &&
                    $breakIn > $request->new_clock_out
                ) {
                    return back()
                        ->withErrors([
                            "new_break_in.$index"
                                => '休憩時間が不適切な値です',
                        ])
                        ->withInput();
                }

                if (
                    !empty($breakOut) &&
                    !empty($request->new_clock_out) &&
                    $breakOut > $request->new_clock_out
                ) {
                    return back()
                        ->withErrors([
                            "new_break_out.$index"
                                => '休憩時間もしくは退勤時間が不適切な値です',
                        ])
                        ->withInput();
                }
            }

            $attendanceRequest =
                AttendanceRequest::create([
                    'attendance_id' => $attendance_id,
                    'requested_clock_in' => $request->new_clock_in,
                    'requested_clock_out' => $request->new_clock_out,
                    'note' => $request->comment,
                    'status' => 0,
                ]);

            foreach ($request->input('new_break_in', []) as $index => $breakIn) {

                $breakOut =
                    $request->new_break_out[$index] ?? null;

                if (
                    empty($breakIn) ||
                    empty($breakOut)
                ) {
                    continue;
                }

                AttendanceRequestBreak::create([
                    'attendance_request_id' =>
                        $attendanceRequest->id,

                    'requested_break_start' =>
                        $breakIn,

                    'requested_break_end' =>
                        $breakOut,
                ]);
            }

            return redirect('/attendance/list');
        }

        /**
         * 勤怠実績のない日の詳細画面を表示する。
         *
         * @param string $work_date
         * @return View|RedirectResponse
         */
        public function showByDate(string $work_date): View|RedirectResponse
        {
            $date = Carbon::createFromFormat(
                '!Y-m-d',
                $work_date
            );

            abort_unless(
                $date && $date->format('Y-m-d') === $work_date,
                404
            );

            $user = Auth::user();

            $attendance = Attendance::where(
                'user_id',
                $user->id
            )
            ->whereDate('work_date', $work_date)
            ->first();

            // 既存の勤怠がある場合は通常の詳細画面へ
            if ($attendance) {
                return redirect(
                    '/attendance/' . $attendance->id
                );
            }

            $data = [
                'id' => 'date/' . $work_date,
                'year' => $date->format('Y年'),
                'date' => $date->format('n月j日'),
                'clock_in' => '',
                'clock_out' => '',
                'comment' => '',
                'application' => null,
                'breaks' => [],
            ];

            return view(
                'user.user-detail',
                compact('user', 'data')
            );
        }
    /**
     * 勤怠実績がない日の修正申請を登録する。
     *
     * @param Request $request
     * @param string $work_date
     * @return RedirectResponse
     */
    public function updateByDate(
        Request $request,
        string $work_date
    ): RedirectResponse
    {
        // 日付の確認
        try {
            $date = Carbon::createFromFormat('!Y-m-d', $work_date);
        } catch (\Exception $e) {
            abort(404);
        }

        abort_unless(
            $date && $date->format('Y-m-d') === $work_date,
            404
        );

        // 過去の日付のみ修正申請を許可する
        abort_if(
            $date->gte(Carbon::today()),
            403,
            '過去の勤怠のみ修正申請できます'
        );

        // 入力内容の検証
        $validated = $request->validate(
            [
                'new_clock_in' => [
                    'required',
                    'date_format:H:i',
                    'before:new_clock_out',
                ],
                'new_clock_out' => [
                    'required',
                    'date_format:H:i',
                ],
                'comment' => [
                    'required',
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
                    'date_format:H:i',
                ],
                'new_break_out.*' => [
                    'nullable',
                    'date_format:H:i',
                ],
            ]
        );

        $breaks = [];

        foreach (
            $request->input('new_break_in', []) as $index => $breakIn
        ) {
            $breakOut = $request->input(
                "new_break_out.$index"
            );

            // 両方空欄なら登録しない
            if (blank($breakIn) && blank($breakOut)) {
                continue;
            }

            // 片方だけ入力されている場合
            if (blank($breakIn) || blank($breakOut)) {
                return back()
                    ->withErrors([
                        "new_break_in.$index" =>
                            '休憩時間が不適切な値です',
                    ])
                    ->withInput();
            }

            // 休憩時間の整合性
            if (
                $breakIn < $validated['new_clock_in'] ||
                $breakIn >= $breakOut ||
                $breakOut > $validated['new_clock_out']
            ) {
                return back()
                    ->withErrors([
                        "new_break_in.$index" =>
                            '休憩時間が不適切な値です',
                    ])
                    ->withInput();
            }

            $breaks[] = [
                'requested_break_start' => $breakIn,
                'requested_break_end' => $breakOut,
            ];
        }

        DB::transaction(function () use (
            $work_date,
            $validated,
            $breaks
        ) {
            $attendance = Attendance::firstOrCreate(
                [
                    'user_id' => Auth::id(),
                    'work_date' => $work_date,
                ],
                [
                    'status' => 0,
                ]
            );

            // 承認待ち申請の重複を防止
            $pendingApplication = AttendanceRequest::where(
                'attendance_id',
                $attendance->id
            )
                ->where('status', 0)
                ->exists();

            if ($pendingApplication) {
                abort(409, '承認待ちの申請が存在します');
            }

            $attendanceRequest = AttendanceRequest::create([
                'attendance_id' => $attendance->id,
                'requested_clock_in' =>
                    $validated['new_clock_in'],
                'requested_clock_out' =>
                    $validated['new_clock_out'],
                'note' => $validated['comment'],
                'status' => 0,
            ]);

            foreach ($breaks as $break) {
                AttendanceRequestBreak::create([
                    'attendance_request_id' =>
                        $attendanceRequest->id,
                    'requested_break_start' =>
                        $break['requested_break_start'],
                    'requested_break_end' =>
                        $break['requested_break_end'],
                ]);
            }
        });

        return redirect('/attendance/list');
    }
}
