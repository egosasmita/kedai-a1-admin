<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class SidebarShiftService
{
    /**
     * @return array{name: string, starts_at: ?string, ends_at: ?string, employee_count: int}
     */
    public function current(): array
    {
        $now = now();
        $currentTime = $now->format('H:i:s');

        $activeShift = DB::table('shifts')
            ->where('is_active', true)
            ->where(function (Builder $query) use ($currentTime): void {
                $query->where(function (Builder $query) use ($currentTime): void {
                    $query->whereColumn('starts_at', '<=', 'ends_at')
                        ->whereTime('starts_at', '<=', $currentTime)
                        ->whereTime('ends_at', '>', $currentTime);
                })->orWhere(function (Builder $query) use ($currentTime): void {
                    $query->whereColumn('starts_at', '>', 'ends_at')
                        ->where(function (Builder $query) use ($currentTime): void {
                            $query->whereTime('starts_at', '<=', $currentTime)
                                ->orWhereTime('ends_at', '>', $currentTime);
                        });
                });
            })
            ->orderBy('sort_order')
            ->first();

        $employeeCount = $activeShift
            ? DB::table('attendances')
                ->where('shift_id', $activeShift->id)
                ->whereDate('attendance_date', $now->toDateString())
                ->whereIn('status', ['present', 'late'])
                ->distinct('user_id')
                ->count('user_id')
            : 0;

        return [
            'name' => $activeShift?->name ?? 'Tidak ada shift aktif',
            'starts_at' => $activeShift ? substr((string) $activeShift->starts_at, 0, 5) : null,
            'ends_at' => $activeShift ? substr((string) $activeShift->ends_at, 0, 5) : null,
            'employee_count' => $employeeCount,
        ];
    }
}
