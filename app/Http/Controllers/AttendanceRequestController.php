<?php

namespace App\Http\Controllers;
use Carbon\Carbon;
use App\Models\AttendanceRequest;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AttendanceRequestController extends Controller
{
    public function index()
    {
        if (Auth::user()->role === 1) {

            $applications = collect();

            foreach (
                AttendanceRequest::with('attendance.user')
                ->latest()
                ->get()
                as $application
            ) {

                $applications->push((object)[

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
                ]);
            }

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
}