<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Attendance;
use Carbon\Carbon;

class AdminStaffAttendanceController extends Controller
{
    public function index(Request $request, $user_id)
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

        $formattedAttendanceRecords = [];

        $startOfMonth = $date->copy()->startOfMonth();
        $endOfMonth = $date->copy()->endOfMonth();

        for (
            $day = $startOfMonth->copy();
            $day->lte($endOfMonth);
            $day->addDay()
        ) {

            $attendance = $attendances->first(
                function ($item) use ($day) {

                    return Carbon::parse(
                        $item->work_date
                    )->format('Y-m-d')
                        === $day->format('Y-m-d');
                }
            );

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
}
