<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PayrollReceiptController extends Controller
{
    public function __invoke(Request $request, int $payroll): View
    {
        $record = DB::table('payrolls')
            ->join('payroll_periods', 'payroll_periods.id', '=', 'payrolls.payroll_period_id')
            ->join('users', 'users.id', '=', 'payrolls.user_id')
            ->leftJoin('employee_profiles', 'employee_profiles.user_id', '=', 'users.id')
            ->where('payrolls.id', $payroll)
            ->where('payrolls.status', 'paid')
            ->when(! $request->user()->is_admin, fn ($query) => $query->where('payrolls.user_id', $request->user()->id))
            ->first([
                'payrolls.id',
                'payrolls.user_id',
                'payrolls.attendance_days',
                'payrolls.absence_days',
                'payrolls.absence_deduction',
                'payrolls.late_deduction',
                'payrolls.base_salary',
                'payrolls.overtime_amount',
                'payrolls.allowances',
                'payrolls.bonus',
                'payrolls.deductions',
                'payrolls.net_pay',
                'payrolls.paid_at',
                'payroll_periods.name as period_name',
                'payroll_periods.starts_on',
                'payroll_periods.ends_on',
                'users.name as employee_name',
                'users.email as employee_email',
                'employee_profiles.position',
                'employee_profiles.employee_number',
            ]);

        abort_if($record === null, 404);

        $payment = DB::table('payroll_payments')
            ->where('payroll_id', $record->id)
            ->latest('paid_at')
            ->first();

        $record->paid_at = $payment->paid_at ?? $record->paid_at;

        return view('payroll.receipt', [
            'payroll' => $record,
            'payment' => $payment,
            'methodLabels' => [
                'cash' => 'Tunai',
                'bank_transfer' => 'Transfer bank',
                'e_wallet' => 'E-wallet',
                'other' => 'Lainnya',
            ],
            'backUrl' => $request->user()->is_admin
                ? route('admin.payroll.index', ['month' => substr($record->starts_on, 0, 7), 'payroll' => $record->id])
                : route('employee.payroll.history'),
        ]);
    }
}
