<?php

namespace App\Http\Controllers;
use Carbon\Carbon;
use App\Models\AttendanceRequest;

use Illuminate\Support\Facades\Auth;
use Illuminate\Contracts\View\View;

class AttendanceRequestController extends Controller
{
    /**
     * ログインユーザーの権限に応じた勤怠修正申請一覧を表示する。
     *
     * @return View
     */
    public function index(): View
    {
        if (Auth::user()->role === 1) {

            $applications = AttendanceRequest::with('attendance.user')
                ->latest()
                ->get()
                ->map(function ($application) {

                    return (object)[
                        'id' => $application->id,

                        'approval_status' =>
                            $application->status == 0
                            ? '承認待ち'
                            : '承認済み',

                        'user' => (object)[
                            'name' =>
                                $application
                                ->attendance
                                ->user
                                ->name,
                        ],

                        'AttendanceRecord' => (object)[
                            'date' =>
                                $application
                                ->attendance
                                ->work_date,
                        ],

                        'comment' =>
                            $application->note,

                        'application_date' =>
                            $application->created_at,
                    ];
                });

            return view(
                'admin.admin-application-list',
                compact('applications')
            );
        }

        $user = Auth::user();

        $applications = AttendanceRequest::whereHas(
            'attendance',
            function ($query) use ($user) {
                $query->where(
                    'user_id',
                    $user->id
                );
            }
        )
        ->with('attendance')
        ->latest()
        ->get();

        $formattedApplications = [];

        foreach ($applications as $application) {

            $formattedApplications[] = [

                'id' => $application->id,

                'approval_status' =>
                    $application->status == 0
                    ? '承認待ち'
                    : '承認済み',

                'date' => Carbon::parse(
                    $application->attendance->work_date
                )->format('Y/m/d'),

                'comment' => $application->note,

                'application_date' =>
                    Carbon::parse(
                        $application->created_at
                    )->format('Y/m/d'),
            ];
        }

        return view(
            'user.user-application-list',
            compact(
                'user',
                'formattedApplications'
            )
        );
    }

    /**
     * ログインユーザーの勤怠修正申請詳細を表示する。
     *
     * @param int $application_id
     * @return View
     */
    public function show(int $application_id): View
    {
        $application = AttendanceRequest::with([
            'attendance.user',
            'attendanceRequestBreaks',
        ])->findOrFail($application_id);

        // 他人の申請を閲覧できないようにする
        abort_unless(
            (int) $application->attendance->user_id === (int) Auth::id(),
            403
        );

        $attendance = $application->attendance;
        $user = $attendance->user;

        $data = [
            'id' => $attendance->id,

            'year' => Carbon::parse(
                $attendance->work_date
            )->format('Y年'),

            'date' => Carbon::parse(
                $attendance->work_date
            )->format('n月j日'),

            'clock_in' => $application->requested_clock_in
                ? Carbon::parse($application->requested_clock_in)->format('H:i')
                : '',

            'clock_out' => $application->requested_clock_out
                ? Carbon::parse($application->requested_clock_out)->format('H:i')
                : '',

            'comment' => $application->note,

            'application' => $application,
            'application_status' => (int) $application->status,

            'breaks' => $application->attendanceRequestBreaks
                ->sortBy('id')
                ->map(function ($break) {
                    return [
                        'break_in' => $break->requested_break_start,
                        'break_out' => $break->requested_break_end,
                    ];
                })
                ->values()
                ->all(),
        ];

        return view(
            'user.user-detail',
            compact('user', 'data')
        );
    }

}