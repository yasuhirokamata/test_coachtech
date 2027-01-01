<?php

namespace App\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceRecordResource extends JsonResource
{
    /**
     * 勤怠データをAPI用の配列に変換する。
     *
     * @param Request $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $totalBreakMinutes = 0;

        if ($this->relationLoaded('breaks')) {
            foreach ($this->breaks as $break) {
                if ($break->break_start && $break->break_end) {
                    $totalBreakMinutes += Carbon::parse(
                        $break->break_start
                    )->diffInMinutes(
                        Carbon::parse($break->break_end)
                    );
                }
            }
        }

        $totalWorkTime = null;

        if ($this->clock_in && $this->clock_out) {
            $workMinutes = Carbon::parse($this->clock_in)
                ->diffInMinutes(Carbon::parse($this->clock_out))
                - $totalBreakMinutes;

            $workMinutes = max(0, $workMinutes);

            $totalWorkTime = sprintf(
                '%02d:%02d',
                intdiv($workMinutes, 60),
                $workMinutes % 60
            );
        }

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,

            'user_name' => $this->whenLoaded(
                'user',
                fn () => $this->user->name
            ),

            'user' => $this->whenLoaded('user', function () {
                return [
                    'id' => $this->user->id,
                    'name' => $this->user->name,
                ];
            }),

            'date' => Carbon::parse($this->work_date)->format('Y-m-d'),

            'clock_in' => $this->clock_in,
            'clock_out' => $this->clock_out,

            'total_time' => $totalWorkTime,

            'total_break_time' => sprintf(
                '%02d:%02d',
                intdiv($totalBreakMinutes, 60),
                $totalBreakMinutes % 60
            ),

            'comment' => $this->note,

            'breaks' => $this->when(
                $request->route('attendanceRecord') !== null,
                fn () => $this->whenLoaded('breaks', function () {
                    return $this->breaks->map(function ($break) {
                        return [
                            'id' => $break->id,
                            'break_in' => $break->break_start,
                            'break_out' => $break->break_end,
                        ];
                    });
                })
            ),

            'applications' => $this->whenLoaded(
                'attendanceRequests',
                function () {
                    return $this->attendanceRequests->map(function ($application) {
                        return [
                            'id' => $application->id,
                            'status' => $application->status,
                            'comment' => $application->note,
                        ];
                    });
                }
            ),
        ];
    }
}
