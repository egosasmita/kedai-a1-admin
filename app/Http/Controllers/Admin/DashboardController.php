<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Menu;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        if (! $request->user()->is_admin) {
            return redirect()->route('employee.dashboard');
        }

        $today = today();
        $weekStart = $today->copy()->subDays(6);

        $employeeSummary = DB::table('users')
            ->leftJoin('employee_profiles', 'employee_profiles.user_id', '=', 'users.id')
            ->where('users.is_admin', false)
            ->selectRaw("
                COUNT(*) as total,
                COALESCE(SUM(CASE WHEN employee_profiles.id IS NULL OR employee_profiles.employment_status = 'active' THEN 1 ELSE 0 END), 0) as active,
                COALESCE(SUM(CASE WHEN employee_profiles.employment_status = 'inactive' THEN 1 ELSE 0 END), 0) as inactive,
                COALESCE(SUM(CASE WHEN employee_profiles.employment_status = 'resigned' THEN 1 ELSE 0 END), 0) as resigned
            ")
            ->first();
        $employeeCount = (int) $employeeSummary->active;
        $menuCount = Menu::count();
        $availableMenuCount = Menu::where('is_available', true)->count();

        $todayAttendance = $this->activeEmployeeAttendances()
            ->whereDate('attendances.attendance_date', $today)
            ->whereIn('attendances.status', ['present', 'late'])
            ->distinct('attendances.user_id')
            ->count('attendances.user_id');

        $stockSummary = DB::table('stock_items')
            ->where('is_active', true)
            ->selectRaw('
                COUNT(*) as item_count,
                COALESCE(SUM(quantity * unit_cost), 0) as stock_value,
                COALESCE(SUM(CASE WHEN quantity > minimum_quantity THEN 1 ELSE 0 END), 0) as safe_stock_count,
                COALESCE(SUM(CASE WHEN quantity <= minimum_quantity THEN 1 ELSE 0 END), 0) as low_stock_count
            ')
            ->first();
        $lowStockCount = (int) $stockSummary->low_stock_count;

        $payrollMonth = $today->copy()->startOfMonth();
        $payrollPeriod = DB::table('payroll_periods')
            ->where('starts_on', $payrollMonth->toDateString())
            ->where('ends_on', $payrollMonth->copy()->endOfMonth()->toDateString())
            ->first();
        $payrollQuery = DB::table('payrolls');
        if ($payrollPeriod === null) {
            $payrollQuery->whereRaw('1 = 0');
        } else {
            $payrollQuery->where('payroll_period_id', $payrollPeriod->id);
        }
        $payrollSummary = $payrollQuery
            ->selectRaw('
                COUNT(*) as employee_count,
                COALESCE(SUM(CASE WHEN status = \'paid\' THEN 1 ELSE 0 END), 0) as paid_count,
                COALESCE(SUM(CASE WHEN status != \'paid\' THEN 1 ELSE 0 END), 0) as pending_count,
                COALESCE(SUM(net_pay), 0) as net_total,
                COALESCE(SUM(base_salary), 0) as base_total,
                COALESCE(SUM(COALESCE(overtime_amount, 0) + COALESCE(allowances, 0) + COALESCE(bonus, 0)), 0) as additions_total,
                COALESCE(SUM(deductions), 0) as deductions_total
            ')
            ->first();

        $weeklyAttendance = $this->activeEmployeeAttendances()
            ->selectRaw('attendances.attendance_date, COUNT(DISTINCT attendances.user_id) as present_count')
            ->whereBetween('attendances.attendance_date', [$weekStart->toDateString(), $today->toDateString()])
            ->whereIn('attendances.status', ['present', 'late'])
            ->groupBy('attendances.attendance_date')
            ->pluck('present_count', 'attendance_date');

        $attendanceDays = collect(range(0, 6))->map(function (int $daysAgo) use ($today, $weeklyAttendance, $employeeCount): array {
            $date = $today->copy()->subDays(6 - $daysAgo);
            $presentCount = (int) $weeklyAttendance->get($date->toDateString(), 0);

            return [
                'date' => $date,
                'label' => $date->locale('id')->translatedFormat('D j'),
                'present' => $presentCount,
                'rate' => $employeeCount > 0 ? min(100, (int) round(($presentCount / $employeeCount) * 100)) : 0,
            ];
        });

        $recentActivities = $this->recentActivities();

        return view('dashboard', [
            'menuCount' => $menuCount,
            'availableMenuCount' => $availableMenuCount,
            'employeeCount' => $employeeCount,
            'employeeSummary' => $employeeSummary,
            'todayAttendance' => $todayAttendance,
            'todayAttendanceRate' => $employeeCount > 0 ? min(100, (int) round(($todayAttendance / $employeeCount) * 100)) : 0,
            'lowStockCount' => $lowStockCount,
            'stockSummary' => $stockSummary,
            'payrollSummary' => $payrollSummary,
            'payrollMonthLabel' => $payrollMonth->locale('id')->translatedFormat('F Y'),
            'attendanceDays' => $attendanceDays,
            'weekStart' => $weekStart,
            'today' => $today,
            'recentActivities' => $recentActivities,
            'greeting' => match (true) {
                now()->hour < 11 => 'pagi',
                now()->hour < 15 => 'siang',
                now()->hour < 18 => 'sore',
                default => 'malam',
            },
        ]);
    }

    private function activeEmployeeAttendances(): Builder
    {
        return DB::table('attendances')
            ->join('users', 'users.id', '=', 'attendances.user_id')
            ->leftJoin('employee_profiles', 'employee_profiles.user_id', '=', 'users.id')
            ->where('users.is_admin', false)
            ->where(function (Builder $query): void {
                $query->whereNull('employee_profiles.id')
                    ->orWhere('employee_profiles.employment_status', 'active');
            });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function recentActivities(): Collection
    {
        $attendanceActivities = DB::table('attendances')
            ->join('users', 'users.id', '=', 'attendances.user_id')
            ->leftJoin('employee_profiles', 'employee_profiles.user_id', '=', 'users.id')
            ->whereNotNull('attendances.check_in_at')
            ->select([
                'users.name as actor',
                'employee_profiles.position as detail',
                'attendances.status as status',
                'attendances.check_in_at as happened_at',
            ])
            ->latest('attendances.check_in_at')
            ->limit(5)
            ->get()
            ->map(fn (object $activity): array => [
                'actor' => $activity->actor,
                'detail' => $activity->detail ?: 'Karyawan',
                'status' => $activity->status === 'late' ? 'Terlambat' : 'Check in',
                'status_class' => $activity->status === 'late' ? 'status-late' : 'status-ok',
                'time' => Carbon::parse($activity->happened_at),
            ]);

        $stockActivities = DB::table('stock_transactions')
            ->join('stock_items', 'stock_items.id', '=', 'stock_transactions.stock_item_id')
            ->leftJoin('users', 'users.id', '=', 'stock_transactions.recorded_by')
            ->select([
                'users.name as actor',
                'stock_items.name as item_name',
                'stock_items.unit',
                'stock_transactions.type',
                'stock_transactions.quantity',
                'stock_transactions.occurred_at as happened_at',
            ])
            ->latest('stock_transactions.occurred_at')
            ->limit(5)
            ->get()
            ->map(fn (object $activity): array => [
                'actor' => $activity->actor ?: 'Operasional',
                'detail' => $this->stockActivityDetail($activity),
                'status' => match ($activity->type) {
                    'in' => 'Stok masuk',
                    'out' => 'Stok keluar',
                    default => 'Koreksi stok',
                },
                'status_class' => $activity->type === 'in' ? 'status-ok' : 'status-late',
                'time' => Carbon::parse($activity->happened_at),
            ]);

        return $attendanceActivities
            ->concat($stockActivities)
            ->sortByDesc(fn (array $activity): int => $activity['time']->getTimestamp())
            ->take(3)
            ->values();
    }

    private function stockActivityDetail(object $activity): string
    {
        $quantity = rtrim(rtrim(number_format((float) $activity->quantity, 3, ',', '.'), '0'), ',');

        return "{$quantity} {$activity->unit} · {$activity->item_name}";
    }

}
