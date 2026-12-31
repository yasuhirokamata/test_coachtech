<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceRequestController;
use App\Http\Controllers\AttendanceReportController;

use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminAttendanceController;
use App\Http\Controllers\Admin\AdminStaffController;
use App\Http\Controllers\Admin\AdminStaffAttendanceController;
use App\Http\Controllers\Admin\AdminAttendanceRequestController;
use Illuminate\Http\Request;
use App\Models\Attendance;

Route::get('/', function () {
    return redirect('/login');
});

Route::middleware(['auth', 'general.verified'])->group(function () {

    Route::get('/attendance', [AttendanceController::class, 'index']);

    Route::get('/attendance/list', [AttendanceController::class, 'list']);

    Route::get(
        '/attendance/date/{work_date}',
        [AttendanceController::class, 'showByDate']
    )->where('work_date', '[0-9]{4}-[0-9]{2}-[0-9]{2}');

    Route::post(
        '/attendance/date/{work_date}',
        [AttendanceController::class, 'updateByDate']
    )->where('work_date', '[0-9]{4}-[0-9]{2}-[0-9]{2}');

    Route::get(
        '/attendance/report',
        [AttendanceReportController::class, 'index']
    )->name('attendance.report');

    Route::get(
        '/attendance/{attendance_id}',
        [AttendanceController::class, 'show']
    );

    Route::get(
        '/stamp_correction_request/list',
        [AttendanceRequestController::class, 'index']
    );

    Route::get(
        '/application/{application_id}',
        [AttendanceRequestController::class, 'show']
    );

    Route::post(
        '/attendance',
        [AttendanceController::class, 'store']
    );

    Route::post(
        '/attendance/{attendance_id}',
        function (Request $request, $attendance_id) {

            $user = Auth::user();

            // 一般ユーザーの場合
            if ((int) $user->role === 0) {

                $attendance = Attendance::findOrFail($attendance_id);

                // 自分の勤怠情報のみ修正可能
                abort_unless(
                    (int) $attendance->user_id === (int) $user->id,
                    403
                );

                return app(AttendanceController::class)
                    ->update($request, $attendance_id);
            }

            // 管理者以外のアクセスを拒否
            abort_unless(
                (int) $user->role === 1,
                403
            );

            // 管理者の場合
            return app(AdminAttendanceController::class)
                ->update($request, $attendance_id);
        }
    );

});

Route::get(
    '/admin/login',
    [AdminAuthController::class, 'create']
);

Route::post(
    '/admin/login',
    [AdminAuthController::class, 'store']
);

Route::post('/admin/logout', function () {

    Auth::logout();

    request()->session()->invalidate();

    request()->session()->regenerateToken();

    return redirect('/admin/login');
});

Route::middleware(['auth', 'admin'])->group(function () {

    Route::get(
        '/admin/attendance/list',
        [AdminAttendanceController::class, 'index']
    );

    Route::get(
        '/admin/attendance/{attendance_id}',
        [AdminAttendanceController::class, 'show']
    );

    Route::get(
        '/admin/staff/list',
        [AdminStaffController::class, 'index']
    );

    Route::get(
        '/admin/attendance/staff/{user_id}',
        [AdminStaffAttendanceController::class, 'index']
    );

    Route::post(
        '/export',
        [AdminStaffAttendanceController::class, 'export']
    )->name('admin.staff.export');

    Route::get(
        '/stamp_correction_request/approve/{attendance_correct_request_id}',
        [AdminAttendanceRequestController::class, 'show']
    );

    Route::post(
        '/stamp_correction_request/approve/{attendance_correct_request_id}',
        [AdminAttendanceRequestController::class, 'update']
    );

});