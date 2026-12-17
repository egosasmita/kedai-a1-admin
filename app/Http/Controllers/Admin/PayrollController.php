<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\FonnteWhatsAppService;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PayrollController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'status' => ['nullable', Rule::in(['all', 'draft', 'review', 'ready', 'paid'])],
            'payroll' => ['nullable', 'integer', 'exists:payrolls,id'],
        ]);
        $month = $validated['month'] ?? now()->startOfMonth()->subMonthNoOverflow()->format('Y-m');
        $startsOn = $month.'-01';
        $endsOn = Carbon::parse($startsOn)->endOfMonth()->toDateString();
        $daysInMonth = Carbon::parse($startsOn)->daysInMonth;
        $payday = Carbon::parse($endsOn)->addDay()->locale('id');
        $periodCompleted = today()->toDateString() > $endsOn;
        $period = DB::table('payroll_periods')
            ->where('starts_on', $startsOn)
            ->where('ends_on', $endsOn)
            ->first();

        $payrollFilters = DB::table('payrolls')
            ->when($period !== null, fn (Builder $query) => $query->where('payrolls.payroll_period_id', $period->id), fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->when(
                isset($validated['status']) && $validated['status'] !== 'all',
                fn (Builder $query) => $query->where('payrolls.status', $validated['status']),
            );
        $payrollQuery = (clone $payrollFilters)
            ->join('users', 'users.id', '=', 'payrolls.user_id')
            ->leftJoin('employee_profiles', 'employee_profiles.user_id', '=', 'users.id')
            ->select([
                'payrolls.*',
                'users.name',
                'users.email',
                'employee_profiles.position',
                'employee_profiles.employee_number',
                'employee_profiles.base_salary as monthly_base_salary',
                'employee_profiles.hired_at',
            ]);
        $payrolls = (clone $payrollQuery)->orderBy('users.name')->paginate(8)->withQueryString();
        $selectedPayroll = isset($validated['payroll'])
            ? (clone $payrollQuery)->where('payrolls.id', $validated['payroll'])->first()
            : null;
        $salaryStart = $selectedPayroll?->hired_at && $selectedPayroll->hired_at > $startsOn
            ? $selectedPayroll->hired_at
            : $startsOn;
        $proratedDays = $salaryStart <= $endsOn
            ? (int) Carbon::parse($salaryStart)->diffInDays(Carbon::parse($endsOn)) + 1
            : 0;
        $payrollItems = $selectedPayroll
            ? DB::table('payroll_items')->where('payroll_id', $selectedPayroll->id)->orderBy('created_at')->get()
            : collect();
        $payments = $selectedPayroll
            ? DB::table('payroll_payments')->where('payroll_id', $selectedPayroll->id)->latest('paid_at')->get()
            : collect();

        return view('admin.payroll.index', [
            'month' => $month,
            'latestCompletedMonth' => now()->startOfMonth()->subMonthNoOverflow()->format('Y-m'),
            'daysInMonth' => $daysInMonth,
            'proratedDays' => $proratedDays,
            'payday' => $payday,
            'periodCompleted' => $periodCompleted,
            'period' => $period,
            'payrolls' => $payrolls,
            'selectedPayroll' => $selectedPayroll,
            'payrollItems' => $payrollItems,
            'payments' => $payments,
        ]);
    }

    public function process(Request $request): RedirectResponse
    {
        $validated = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $startsOn = $validated['month'].'-01';
        $endsOn = Carbon::parse($startsOn)->endOfMonth()->toDateString();
        $periodDays = Carbon::parse($startsOn)->daysInMonth;
        $this->ensurePeriodCompleted($endsOn, 'month');

        DB::transaction(function () use ($startsOn, $endsOn, $periodDays, $request): void {
            $period = DB::table('payroll_periods')
                ->where('starts_on', $startsOn)
                ->where('ends_on', $endsOn)
                ->lockForUpdate()
                ->first();

            if ($period?->status === 'paid') {
                throw ValidationException::withMessages(['month' => 'Periode ini sudah dibayar dan tidak dapat dihitung ulang.']);
            }

            $periodId = $period?->id ?? DB::table('payroll_periods')->insertGetId([
                'name' => Carbon::parse($startsOn)->locale('id')->translatedFormat('F Y'),
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
                'status' => 'draft',
                'processed_by' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $employees = DB::table('users')
                ->leftJoin('employee_profiles', 'employee_profiles.user_id', '=', 'users.id')
                ->where('users.is_admin', false)
                ->where(function (Builder $query): void {
                    $query->whereNull('employee_profiles.id')
                        ->orWhere('employee_profiles.employment_status', 'active');
                })
                ->where(function (Builder $query) use ($endsOn): void {
                    $query->whereNull('employee_profiles.hired_at')
                        ->orWhereDate('employee_profiles.hired_at', '<=', $endsOn);
                })
                ->select(['users.id', 'employee_profiles.base_salary', 'employee_profiles.hired_at'])
                ->get();

            $lateFinePerHour = (float) (DB::table('settings')->value('late_fine_per_hour') ?? 0);
            $this->removeFutureHirePayrolls((int) $periodId, $endsOn);

            foreach ($employees as $employee) {
                $employmentStart = $employee->hired_at !== null && $employee->hired_at > $startsOn
                    ? $employee->hired_at
                    : $startsOn;
                $eligibleDays = (int) Carbon::parse($employmentStart)->diffInDays(Carbon::parse($endsOn)) + 1;
                $attendance = DB::table('attendances')
                    ->where('user_id', $employee->id)
                    ->whereBetween('attendance_date', [$employmentStart, $endsOn])
                    ->selectRaw("SUM(CASE WHEN status IN ('present', 'late') THEN 1 ELSE 0 END) as attendance_days, SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late_count, SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absence_days")
                    ->first();
                $lateHours = DB::table('attendances')
                    ->where('user_id', $employee->id)
                    ->whereBetween('attendance_date', [$employmentStart, $endsOn])
                    ->where('status', 'late')
                    ->pluck('late_minutes')
                    ->sum(fn ($minutes): int => (int) ceil(max(0, (int) $minutes) / 60));
                $payroll = DB::table('payrolls')
                    ->where('payroll_period_id', $periodId)
                    ->where('user_id', $employee->id)
                    ->first();

                if ($payroll !== null && in_array($payroll->status, ['ready', 'paid'], true)) {
                    continue;
                }

                $monthlySalary = (float) ($employee->base_salary ?? 0);
                $absenceDays = (int) ($attendance->absence_days ?? 0);
                $dailyRate = $monthlySalary / $periodDays;
                $proratedBaseSalary = round($dailyRate * $eligibleDays, 2);
                $absenceDeduction = min($proratedBaseSalary, round($dailyRate * $absenceDays, 2));
                $lateDeduction = round($lateHours * $lateFinePerHour, 2);
                $additions = DB::table('payroll_items')
                    ->where('payroll_id', $payroll?->id)
                    ->selectRaw("
                        COALESCE(SUM(CASE WHEN type = 'allowance' THEN amount ELSE 0 END), 0) as allowances,
                        COALESCE(SUM(CASE WHEN type = 'bonus' THEN amount ELSE 0 END), 0) as bonus,
                        COALESCE(SUM(CASE WHEN type = 'overtime' THEN amount ELSE 0 END), 0) as overtime_amount,
                        COALESCE(SUM(CASE WHEN type = 'deduction' THEN amount ELSE 0 END), 0) as deductions
                    ")
                    ->first();
                $values = [
                    'attendance_days' => (int) ($attendance->attendance_days ?? 0),
                    'late_count' => (int) ($attendance->late_count ?? 0),
                    'absence_days' => $absenceDays,
                    'absence_deduction' => $absenceDeduction,
                    'late_deduction' => $lateDeduction,
                    'base_salary' => $proratedBaseSalary,
                    'overtime_amount' => (float) $additions->overtime_amount,
                    'allowances' => (float) $additions->allowances,
                    'bonus' => (float) $additions->bonus,
                    'deductions' => $absenceDeduction + $lateDeduction + (float) $additions->deductions,
                    'net_pay' => $proratedBaseSalary + (float) $additions->overtime_amount
                        + (float) $additions->allowances + (float) $additions->bonus
                        - $absenceDeduction - $lateDeduction - (float) $additions->deductions,
                    'status' => 'review',
                    'updated_at' => now(),
                ];

                if ($payroll === null) {
                    DB::table('payrolls')->insert([
                        ...$values,
                        'payroll_period_id' => $periodId,
                        'user_id' => $employee->id,
                        'overtime_hours' => 0,
                        'created_at' => now(),
                    ]);
                } else {
                    DB::table('payrolls')->where('id', $payroll->id)->update($values);
                }
            }

            DB::table('payroll_periods')->where('id', $periodId)->update([
                'status' => 'calculated',
                'processed_by' => $request->user()->id,
                'updated_at' => now(),
            ]);
        });

        return redirect()->route('admin.payroll.index', ['month' => $validated['month']])
            ->with('status', 'Perhitungan gaji periode berhasil diperbarui.');
    }

    public function addItem(Request $request, int $payroll): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', Rule::in(['allowance', 'bonus', 'overtime', 'deduction'])],
            'label' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999.99'],
        ]);

        DB::transaction(function () use ($validated, $payroll): void {
            $record = DB::table('payrolls')->where('id', $payroll)->lockForUpdate()->first();
            if ($record === null) {
                abort(404);
            }
            if ($record->status === 'paid') {
                throw ValidationException::withMessages(['amount' => 'Komponen tidak dapat diubah setelah gaji dibayar.']);
            }
            $period = DB::table('payroll_periods')->where('id', $record->payroll_period_id)->first();
            if ($period?->status === 'paid') {
                throw ValidationException::withMessages(['amount' => 'Periode gaji ini sudah ditutup.']);
            }

            DB::table('payroll_items')->insert([
                'payroll_id' => $record->id,
                ...$validated,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $sums = DB::table('payroll_items')
                ->where('payroll_id', $record->id)
                ->selectRaw("
                    COALESCE(SUM(CASE WHEN type = 'allowance' THEN amount ELSE 0 END), 0) as allowances,
                    COALESCE(SUM(CASE WHEN type = 'bonus' THEN amount ELSE 0 END), 0) as bonus,
                    COALESCE(SUM(CASE WHEN type = 'overtime' THEN amount ELSE 0 END), 0) as overtime_amount,
                    COALESCE(SUM(CASE WHEN type = 'deduction' THEN amount ELSE 0 END), 0) as deductions
                ")
                ->first();
            DB::table('payrolls')->where('id', $record->id)->update([
                'allowances' => $sums->allowances,
                'bonus' => $sums->bonus,
                'overtime_amount' => $sums->overtime_amount,
                'deductions' => (float) $record->absence_deduction + (float) $record->late_deduction + (float) $sums->deductions,
                'net_pay' => (float) $record->base_salary + (float) $sums->allowances
                    + (float) $sums->bonus + (float) $sums->overtime_amount
                    - (float) $record->absence_deduction - (float) $record->late_deduction - (float) $sums->deductions,
                'status' => 'review',
                'updated_at' => now(),
            ]);
        });

        return redirect()->route('admin.payroll.index', [
            'month' => $request->input('month'),
            'payroll' => $payroll,
        ])->with('status', 'Komponen gaji berhasil ditambahkan.');
    }

    public function pay(Request $request, int $payroll, FonnteWhatsAppService $fonnte): RedirectResponse
    {
        $validated = $request->validate([
            'method' => ['required', Rule::in(['cash', 'bank_transfer', 'e_wallet', 'other'])],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);

        $payment = DB::transaction(function () use ($validated, $payroll, $request): array {
            $record = DB::table('payrolls')->where('id', $payroll)->lockForUpdate()->first();
            if ($record === null) {
                abort(404);
            }
            if ($record->status === 'paid') {
                throw ValidationException::withMessages(['method' => 'Gaji ini sudah dibayar.']);
            }
            if (! in_array($record->status, ['review', 'ready'], true)) {
                throw ValidationException::withMessages(['method' => 'Hitung gaji periode ini sebelum mencatat pembayaran.']);
            }
            $period = DB::table('payroll_periods')->where('id', $record->payroll_period_id)->first();
            if ($period === null) {
                throw ValidationException::withMessages(['method' => 'Periode penggajian tidak ditemukan.']);
            }
            $this->ensurePeriodCompleted($period->ends_on, 'method');
            $hiredAt = DB::table('employee_profiles')->where('user_id', $record->user_id)->value('hired_at');
            if ($hiredAt !== null && $hiredAt > $period->ends_on) {
                throw ValidationException::withMessages(['method' => 'Karyawan belum mulai bekerja pada periode penggajian ini.']);
            }

            $now = now();
            DB::table('payroll_payments')->insert([
                'payroll_id' => $record->id,
                'processed_by' => $request->user()->id,
                'amount' => $record->net_pay,
                'method' => $validated['method'],
                'reference' => filled($validated['reference'] ?? null) ? trim($validated['reference']) : null,
                'paid_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('payrolls')->where('id', $record->id)->update([
                'status' => 'paid',
                'paid_at' => $now,
                'updated_at' => $now,
            ]);

            $remaining = DB::table('payrolls')
                ->where('payroll_period_id', $record->payroll_period_id)
                ->where('status', '!=', 'paid')
                ->exists();
            if (! $remaining) {
                DB::table('payroll_periods')->where('id', $record->payroll_period_id)->update([
                    'status' => 'paid',
                    'paid_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $employee = DB::table('users')
                ->leftJoin('employee_profiles', 'employee_profiles.user_id', '=', 'users.id')
                ->where('users.id', $record->user_id)
                ->first(['users.name', 'employee_profiles.whatsapp_phone']);

            return [
                'month' => substr($period->starts_on, 0, 7),
                'starts_on' => $period->starts_on,
                'payroll_id' => (int) $record->id,
                'employee_name' => $employee->name ?? 'Karyawan',
                'whatsapp_phone' => $employee->whatsapp_phone ?? null,
                'amount' => (float) $record->net_pay,
                'paid_at' => $now,
                'method' => $validated['method'],
            ];
        });

        $notificationFailure = $this->notifyPayrollPaid($payment, $fonnte);

        $status = $notificationFailure === null
            ? 'Pembayaran gaji berhasil dicatat dan diteruskan ke Fonnte.'
            : 'Pembayaran gaji berhasil dicatat, tetapi notifikasi WhatsApp tidak terkirim: '.$notificationFailure;

        return redirect()->route('admin.payroll.index', ['month' => $payment['month'], 'payroll' => $payroll])
            ->with('status', $status);
    }

    public function payAll(Request $request, FonnteWhatsAppService $fonnte): RedirectResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'method' => ['required', Rule::in(['cash', 'bank_transfer', 'e_wallet', 'other'])],
        ]);
        $startsOn = $validated['month'].'-01';
        $endsOn = Carbon::parse($startsOn)->endOfMonth()->toDateString();

        $payments = DB::transaction(function () use ($validated, $startsOn, $endsOn, $request): array {
            $period = DB::table('payroll_periods')
                ->where('starts_on', $startsOn)
                ->where('ends_on', $endsOn)
                ->first();

            if ($period === null) {
                return [];
            }
            $this->ensurePeriodCompleted($period->ends_on, 'month');
            $this->removeFutureHirePayrolls((int) $period->id, $period->ends_on);

            $records = DB::table('payrolls')
                ->join('users', 'users.id', '=', 'payrolls.user_id')
                ->leftJoin('employee_profiles', 'employee_profiles.user_id', '=', 'users.id')
                ->where('payrolls.payroll_period_id', $period->id)
                ->whereIn('payrolls.status', ['review', 'ready'])
                ->where(function (Builder $query) use ($period): void {
                    $query->whereNull('employee_profiles.hired_at')
                        ->orWhereDate('employee_profiles.hired_at', '<=', $period->ends_on);
                })
                ->orderBy('payrolls.id')
                ->lockForUpdate()
                ->get([
                    'payrolls.id',
                    'payrolls.user_id',
                    'payrolls.net_pay',
                    'users.name as employee_name',
                    'employee_profiles.whatsapp_phone',
                ]);

            if ($records->isEmpty()) {
                return [];
            }

            $now = now();
            $notifications = [];
            foreach ($records as $record) {
                DB::table('payroll_payments')->insert([
                    'payroll_id' => $record->id,
                    'processed_by' => $request->user()->id,
                    'amount' => $record->net_pay,
                    'method' => $validated['method'],
                    'reference' => null,
                    'paid_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                DB::table('payrolls')->where('id', $record->id)->update([
                    'status' => 'paid',
                    'paid_at' => $now,
                    'updated_at' => $now,
                ]);

                $notifications[] = [
                    'month' => $validated['month'],
                    'starts_on' => $startsOn,
                    'payroll_id' => (int) $record->id,
                    'employee_name' => $record->employee_name,
                    'whatsapp_phone' => $record->whatsapp_phone,
                    'amount' => (float) $record->net_pay,
                    'paid_at' => $now->copy(),
                    'method' => $validated['method'],
                ];
            }

            $remaining = DB::table('payrolls')
                ->where('payroll_period_id', $period->id)
                ->where('status', '!=', 'paid')
                ->exists();
            if (! $remaining) {
                DB::table('payroll_periods')->where('id', $period->id)->update([
                    'status' => 'paid',
                    'paid_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            return $notifications;
        });

        if ($payments === []) {
            return redirect()->route('admin.payroll.index', ['month' => $validated['month']])
                ->with('status', 'Tidak ada gaji berstatus Perlu ditinjau atau Siap dibayar pada periode terpilih.');
        }

        $notificationFailures = [];
        foreach ($payments as $payment) {
            $failure = $this->notifyPayrollPaid($payment, $fonnte);
            if ($failure !== null) {
                $notificationFailures[] = $failure;
            }
        }

        $methodLabels = [
            'cash' => 'tunai',
            'bank_transfer' => 'transfer bank',
            'e_wallet' => 'e-wallet',
            'other' => 'lainnya',
        ];
        $paymentCount = count($payments);
        $sentCount = $paymentCount - count($notificationFailures);
        $status = "Pembayaran massal berhasil dicatat untuk {$paymentCount} karyawan melalui {$methodLabels[$validated['method']]}. ";
        $status .= "Notifikasi WhatsApp diteruskan ke Fonnte untuk {$sentCount} dari {$paymentCount} karyawan.";
        if ($notificationFailures !== []) {
            $status .= ' Gagal: '.implode(' ', array_unique($notificationFailures));
        }

        return redirect()->route('admin.payroll.index', ['month' => $validated['month']])
            ->with('status', $status);
    }

    /**
     * @param  array{month: string, starts_on: string, payroll_id: int, employee_name: string, whatsapp_phone: ?string, amount: float, paid_at: Carbon, method: string}  $payment
     */
    private function notifyPayrollPaid(array $payment, FonnteWhatsAppService $fonnte): ?string
    {
        $phone = $payment['whatsapp_phone'];
        if (! is_string($phone) || trim($phone) === '') {
            Log::warning('Employee WhatsApp number is not configured for payroll notification.', [
                'payroll_id' => $payment['payroll_id'],
            ]);

            return 'nomor WhatsApp belum diisi di profil karyawan.';
        }

        $paymentMethods = [
            'cash' => 'tunai',
            'bank_transfer' => 'transfer bank',
            'e_wallet' => 'e-wallet',
            'other' => 'lainnya',
        ];
        $message = sprintf(
            'Halo %s, pembayaran gaji periode %s sebesar Rp %s telah dibayar pada %s melalui %s. Terima kasih.',
            $payment['employee_name'],
            Carbon::parse($payment['starts_on'])->locale('id')->translatedFormat('F Y'),
            number_format($payment['amount'], 0, ',', '.'),
            $payment['paid_at']->copy()->locale('id')->translatedFormat('d F Y H:i'),
            $paymentMethods[$payment['method']],
        );

        return $fonnte->sendText($phone, $message, $payment['payroll_id']);
    }

    private function ensurePeriodCompleted(string $endsOn, string $field): void
    {
        if (today()->toDateString() <= $endsOn) {
            $payday = Carbon::parse($endsOn)->addDay()->locale('id')->translatedFormat('j F Y');
            throw ValidationException::withMessages([
                $field => "Penghitungan dan pembayaran gaji baru tersedia mulai {$payday}, setelah periode berakhir.",
            ]);
        }
    }

    private function removeFutureHirePayrolls(int $periodId, string $endsOn): void
    {
        $payrollIds = DB::table('payrolls')
            ->join('employee_profiles', 'employee_profiles.user_id', '=', 'payrolls.user_id')
            ->where('payrolls.payroll_period_id', $periodId)
            ->whereDate('employee_profiles.hired_at', '>', $endsOn)
            ->whereIn('payrolls.status', ['draft', 'review', 'ready'])
            ->whereNotExists(function (Builder $query): void {
                $query->selectRaw('1')
                    ->from('payroll_payments')
                    ->whereColumn('payroll_payments.payroll_id', 'payrolls.id');
            })
            ->pluck('payrolls.id');

        if ($payrollIds->isNotEmpty()) {
            DB::table('payrolls')->whereIn('id', $payrollIds)->delete();
        }
    }
}
