<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Contracts\View\View;
use App\Models\Attendance;
use Carbon\Carbon;

class AttendanceReportController extends Controller
{
    /**
     * ログインユーザーの勤怠レポートを表示する。
     *
     * @param Request $request
     * @return View
     */
    public function index(Request $request): View
    {
        // 管理者は一般ユーザー用レポートを利用できない
        abort_unless(
            (int) $request->user()->role === 0,
            403
        );

        // 当月の月初
        $currentMonth = Carbon::today()->startOfMonth();

        // 5か月前の月初
        $startMonth = $currentMonth->copy()->subMonths(5);

        // 当月の月末
        $endMonth = $currentMonth->copy()->endOfMonth();

        // ログインユーザーの過去5か月＋当月の勤怠を取得
        $attendances = Attendance::with('breaks')
            ->where('user_id', $request->user()->id)
            ->whereBetween('work_date', [
                $startMonth->toDateString(),
                $endMonth->toDateString(),
            ])
            ->orderBy('work_date')
            ->get();

        // 過去5か月＋当月の集計用配列
        $monthlyReports = [];
        $completedWorkDays = 0;
        $lateCount = 0;
        $earlyLeaveCount = 0;
        $longWorkDays = 0;

        $monthlyReports = collect(range(5, 0))
            ->mapWithKeys(function (int $i) use ($currentMonth): array {
                $month = $currentMonth->copy()->subMonths($i)->format('Y-m');

                return [
                    $month => [
                        'month' => $month,
                        'work_minutes' => 0,
                        'overtime_minutes' => 0,
                    ],
                ];
            })
            ->all();

        // 出勤・退勤がそろっている勤怠だけを集計する
        $attendances
            ->filter(function ($attendance): bool {
                return (bool) ($attendance->clock_in && $attendance->clock_out);
            })
            ->each(function ($attendance) use (
                $currentMonth,
                &$monthlyReports,
                &$completedWorkDays,
                &$lateCount,
                &$earlyLeaveCount,
                &$longWorkDays
            ): void {
                $month = Carbon::parse($attendance->work_date)->format('Y-m');

            // 休憩時間を分単位で計算
            $breakMinutes = $attendance->breaks
                ->filter(function ($break): bool {
                    return $break->break_start && $break->break_end;
                })
                ->sum(function ($break): int {
                    return Carbon::parse($break->break_start)
                        ->diffInMinutes(Carbon::parse($break->break_end));
                });

            // 実労働時間
            $workMinutes = Carbon::parse($attendance->clock_in)
                ->diffInMinutes(Carbon::parse($attendance->clock_out))
                - $breakMinutes;

            // マイナス値を防ぐ
            $workMinutes = max(0, $workMinutes);
            $completedWorkDays++;

            // 1日8時間を超えた分を残業時間とする
            $overtimeMinutes = max(0, $workMinutes - 480);

            // 月別に加算
            $monthlyReports[$month]['work_minutes'] += $workMinutes;
            $monthlyReports[$month]['overtime_minutes'] += $overtimeMinutes;

            // 異常検知は当月のみ対象
            if ($month === $currentMonth->format('Y-m')) {

                // 遅刻：09:00より遅い出勤
                if (
                    Carbon::parse($attendance->clock_in)->format('H:i') > '09:00'
                ) {
                    $lateCount++;
                }

                // 早退：18:00より早い退勤
                if (
                    Carbon::parse($attendance->clock_out)->format('H:i') < '18:00'
                ) {
                    $earlyLeaveCount++;
                }

                // 長時間労働：実労働時間が10時間超
                if ($workMinutes > 600) {
                    $longWorkDays++;
                }
            }
        });

        // 6か月間の総労働時間
        $totalWorkMinutes = array_sum(
            array_column($monthlyReports, 'work_minutes')
        );

        // 6か月間の総残業時間
        $totalOvertimeMinutes = array_sum(
            array_column($monthlyReports, 'overtime_minutes')
        );

        // 1日あたりの平均労働時間
        $averageWorkMinutes = $completedWorkDays > 0
            ? (int) round($totalWorkMinutes / $completedWorkDays)
            : 0;

        // 基本サマリー
        $summary = [
            'total_work_minutes' => $totalWorkMinutes,
            'total_overtime_minutes' => $totalOvertimeMinutes,
            'avg_work_minutes' => $averageWorkMinutes,
        ];

        // 月次推移
        $monthlyTrend = array_values($monthlyReports);

        // 今月の異常検知
        $anomalies = [
            'late_count' => $lateCount,
            'early_leave_count' => $earlyLeaveCount,
            'long_work_count' => $longWorkDays,
        ];

        return view(
            'reports.index',
            compact(
                'summary',
                'monthlyTrend',
                'anomalies'
            )
        );
    }
}
