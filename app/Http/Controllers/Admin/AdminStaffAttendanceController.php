<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Attendance;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminStaffAttendanceController extends Controller
{
    /**
     * 指定されたスタッフの月次勤怠一覧を表示する。
     *
     * @param Request $request
     * @param int $user_id
     * @return View
     */
    public function index(Request $request, int $user_id): View
    {
        $user = User::findOrFail($user_id);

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
            ->where('user_id', $user_id)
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

                    $totalBreakMinutes +=
                        Carbon::parse(
                            $break->break_end
                        )->diffInMinutes(
                            Carbon::parse(
                                $break->break_start
                            )
                        );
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

                $workMinutes =
                    Carbon::parse(
                        $attendance->clock_out
                    )->diffInMinutes(
                        Carbon::parse(
                            $attendance->clock_in
                        )
                    ) - $totalBreakMinutes;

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
            'admin.staff-attendance-list',
            compact(
                'user',
                'date',
                'previousMonth',
                'nextMonth',
                'formattedAttendanceRecords'
            )
        );
    }

    /**
     * 指定スタッフの月次勤怠データをCSV出力する。
     *
     * @param Request $request
     * @return StreamedResponse
     */
    public function export(Request $request): StreamedResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'year_month' => ['required', 'date_format:Y-m'],
        ]);

        $userId = (int) $validated['user_id'];

        $date = Carbon::createFromFormat(
            '!Y-m',
            $validated['year_month']
        );

        $attendances = Attendance::with('breaks')
            ->where('user_id', $userId)
            ->whereYear('work_date', $date->year)
            ->whereMonth('work_date', $date->month)
            ->orderBy('work_date')
            ->get()
            ->keyBy(function ($attendance) {
                return Carbon::parse($attendance->work_date)
                    ->format('Y-m-d');
            });

        $filename = sprintf(
            'attendance_%d_%s.csv',
            $userId,
            $date->format('Y_m')
        );

        return response()->streamDownload(
            function () use ($attendances, $date) {
                $output = fopen('php://output', 'w');

                // Excelで文字化けしにくいようUTF-8 BOMを付与
                fwrite($output, "\xEF\xBB\xBF");

                fputcsv($output, [
                    '日付',
                    '出勤',
                    '退勤',
                    '休憩',
                    '合計',
                ]);

                $startOfMonth = $date->copy()->startOfMonth();
                $endOfMonth = $date->copy()->endOfMonth();

                for (
                    $day = $startOfMonth->copy();
                    $day->lte($endOfMonth);
                    $day->addDay()
                ) {
                    $attendance = $attendances->get(
                        $day->format('Y-m-d')
                    );

                    if (!$attendance) {
                        fputcsv($output, [
                            $day->format('m/d'),
                            '',
                            '',
                            '',
                            '',
                        ]);

                        continue;
                    }

                    $totalBreakMinutes = 0;

                    foreach ($attendance->breaks as $break) {
                        if ($break->break_start && $break->break_end) {
                            $totalBreakMinutes += Carbon::parse(
                                $break->break_end
                            )->diffInMinutes(
                                Carbon::parse($break->break_start)
                            );
                        }
                    }

                    $totalBreakTime = sprintf(
                        '%d:%02d',
                        intdiv($totalBreakMinutes, 60),
                        $totalBreakMinutes % 60
                    );

                    $totalWorkTime = '';

                    if ($attendance->clock_in && $attendance->clock_out) {
                        $workMinutes = Carbon::parse(
                            $attendance->clock_out
                        )->diffInMinutes(
                            Carbon::parse($attendance->clock_in)
                        ) - $totalBreakMinutes;

                        $totalWorkTime = sprintf(
                            '%d:%02d',
                            intdiv($workMinutes, 60),
                            $workMinutes % 60
                        );
                    }

                    fputcsv($output, [
                        $day->format('m/d'),
                        $attendance->clock_in
                            ? Carbon::parse($attendance->clock_in)
                                ->format('H:i')
                            : '',
                        $attendance->clock_out
                            ? Carbon::parse($attendance->clock_out)
                                ->format('H:i')
                            : '',
                        $totalBreakTime,
                        $totalWorkTime,
                    ]);
                }

                fclose($output);
            },
            $filename,
            [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ]
        );
    }
}
