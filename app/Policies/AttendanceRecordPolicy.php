<?php

namespace App\Policies;

use App\Models\Attendance;
use App\Models\User;

class AttendanceRecordPolicy
{
    /**
     * 管理者はすべての勤怠操作を許可する。
     */
    public function before(User $user, string $ability): ?bool
    {
        if ((int) $user->role === 1) {
            return true;
        }

        return null;
    }

    /**
     * 本人の勤怠のみ更新を許可する。
     */
    public function update(User $user, Attendance $attendance): bool
    {
        return (int) $user->id === (int) $attendance->user_id;
    }

    /**
     * 本人の勤怠のみ削除を許可する。
     */
    public function delete(User $user, Attendance $attendance): bool
    {
        return (int) $user->id === (int) $attendance->user_id;
    }
}
