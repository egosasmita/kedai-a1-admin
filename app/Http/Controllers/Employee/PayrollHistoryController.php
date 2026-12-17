<?php

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PayrollHistoryController extends Controller
{
    public function index(Request $request): View
    {
        $payrolls = DB::table('payrolls')
            ->join('payroll_periods', 'payroll_periods.id', '=', 'payrolls.payroll_period_id')
            ->where('payrolls.user_id', $request->user()->id)
            ->select([
                'payrolls.id as payroll_id',
                'payroll_periods.name as period_name',
                'payrolls.base_salary',
                'payrolls.overtime_amount',
                'payrolls.allowances',
                'payrolls.bonus',
                'payrolls.deductions',
                'payrolls.net_pay',
                'payrolls.status',
                'payrolls.paid_at',
            ])
            ->orderByDesc('payroll_periods.starts_on')
            ->paginate(10);

        return view('employee.payroll.history', ['payrolls' => $payrolls]);
    }
}
