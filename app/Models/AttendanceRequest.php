<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceRequest extends Model
{
    use HasFactory;
    protected $fillable = [
        'attendance_id',
        'requested_clock_in',
        'requested_clock_out',
        'note',
        'status',
    ];

    /**
     * 修正申請が属する勤怠を取得する。
     *
     * @return BelongsTo
     */
    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }

    /**
     * 修正申請に紐づく休憩修正データを取得する。
     *
     * @return HasMany
     */
    public function attendanceRequestBreaks(): HasMany
    {
        return $this->hasMany(AttendanceRequestBreak::class);
    }
}
