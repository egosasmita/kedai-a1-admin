<?php

namespace App\Services;

use Carbon\Carbon;
use Generator;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

class OperationalReportService
{
    /**
     * @return Generator<int, array<int, mixed>>
     */
    public function rows(string $report, string $startsOn, string $endsOn, bool $isAdmin, int $userId): Generator
    {
        return match ($report) {
            'stock' => $this->stockRows($startsOn, $endsOn),
            'attendance' => $this->attendanceRows($startsOn, $endsOn, $isAdmin, $userId),
            'payroll' => $this->payrollRows($startsOn, $endsOn, $isAdmin, $userId),
            default => throw new \InvalidArgumentException('Jenis laporan tidak dikenal.'),
        };
    }

    /**
     * @return Generator<int, array<int, mixed>>
     */
    private function stockRows(string $startsOn, string $endsOn): Generator
    {
        yield [
            'Kategori',
            'Waktu',
            'Bahan Baku',
            'SKU',
            'Jenis',
            'Jumlah',
            'Satuan',
            'Batas Minimum',
            'Dicatat Oleh',
            'Referensi',
            'Catatan',
            'Kondisi Saat Diunduh',
        ];

        $transactions = DB::table('stock_transactions')
            ->join('stock_items', 'stock_items.id', '=', 'stock_transactions.stock_item_id')
            ->leftJoin('users', 'users.id', '=', 'stock_transactions.recorded_by')
            ->whereBetween('stock_transactions.occurred_at', [$startsOn.' 00:00:00', $endsOn.' 23:59:59'])
            ->orderBy('stock_transactions.occurred_at')
            ->orderBy('stock_transactions.id')
            ->select([
                'stock_transactions.occurred_at',
                'stock_transactions.type',
                'stock_transactions.quantity',
                'stock_transactions.reference',
                'stock_transactions.notes',
                'stock_items.name as item_name',
                'stock_items.sku',
                'stock_items.unit',
                'stock_items.minimum_quantity',
                'users.name as recorder_name',
            ])
            ->cursor();

        foreach ($transactions as $transaction) {
            yield [
                'Pergerakan stok',
                Carbon::parse($transaction->occurred_at)->locale('id')->translatedFormat('d M Y H:i'),
                $transaction->item_name,
                $transaction->sku,
                ['in' => 'Stok masuk', 'out' => 'Stok keluar', 'adjustment' => 'Penyesuaian'][$transaction->type] ?? $transaction->type,
                (float) $transaction->quantity,
                $transaction->unit,
                (float) $transaction->minimum_quantity,
                $transaction->recorder_name,
                $transaction->reference,
                $transaction->notes,
                null,
            ];
        }

        $lowStockItems = DB::table('stock_items')
            ->where('is_active', true)
            ->whereColumn('quantity', '<=', 'minimum_quantity')
            ->orderBy('name')
            ->select(['name', 'sku', 'quantity', 'unit', 'minimum_quantity'])
            ->cursor();

        foreach ($lowStockItems as $item) {
            yield [
                'Stok rendah saat diunduh',
                now()->locale('id')->translatedFormat('d M Y H:i'),
                $item->name,
                $item->sku,
                'Stok menipis',
                (float) $item->quantity,
                $item->unit,
                (float) $item->minimum_quantity,
                null,
                null,
                null,
                (float) $item->quantity <= 0 ? 'Habis' : 'Menipis',
            ];
        }
    }

    /**
     * @return Generator<int, array<int, mixed>>
     */
    private function attendanceRows(string $startsOn, string $endsOn, bool $isAdmin, int $userId): Generator
    {
        yield [
            'No.',
            'Nomor Karyawan',
            'Nama Karyawan',
            'Jabatan',
            'Hadir',
            'Terlambat',
            'Izin/Cuti',
            'Tidak Hadir',
            'Total Catatan',
            'Persentase Kehadiran',
        ];

        $employees = DB::table('users')
            ->leftJoin('employee_profiles', 'employee_profiles.user_id', '=', 'users.id')
            ->leftJoin('attendances', function (JoinClause $join) use ($startsOn, $endsOn): void {
                $join->on('attendances.user_id', '=', 'users.id')
                    ->whereBetween('attendances.attendance_date', [$startsOn, $endsOn]);
            })
            ->where('users.is_admin', false)
            ->when(! $isAdmin, fn (Builder $query) => $query->where('users.id', $userId))
            ->select([
                'users.id',
                'users.name',
                'employee_profiles.employee_number',
                'employee_profiles.position',
            ])
            ->selectRaw("
                COALESCE(SUM(CASE WHEN attendances.status = 'present' THEN 1 ELSE 0 END), 0) as present_days,
                COALESCE(SUM(CASE WHEN attendances.status = 'late' THEN 1 ELSE 0 END), 0) as late_days,
                COALESCE(SUM(CASE WHEN attendances.status = 'leave' THEN 1 ELSE 0 END), 0) as leave_days,
                COALESCE(SUM(CASE WHEN attendances.status = 'absent' THEN 1 ELSE 0 END), 0) as absent_days,
                COUNT(attendances.id) as recorded_days
            ")
            ->groupBy('users.id', 'users.name', 'employee_profiles.employee_number', 'employee_profiles.position')
            ->orderBy('users.name')
            ->cursor();

        foreach ($employees as $index => $employee) {
            $recordedDays = (int) $employee->recorded_days;
            $attendedDays = (int) $employee->present_days + (int) $employee->late_days;

            yield [
                $index + 1,
                $employee->employee_number,
                $employee->name,
                $employee->position,
                (int) $employee->present_days,
                (int) $employee->late_days,
                (int) $employee->leave_days,
                (int) $employee->absent_days,
                $recordedDays,
                $recordedDays > 0 ? number_format($attendedDays / $recordedDays * 100, 1, '.', '').'%' : '0.0%',
            ];
        }
    }

    /**
     * @return Generator<int, array<int, mixed>>
     */
    private function payrollRows(string $startsOn, string $endsOn, bool $isAdmin, int $userId): Generator
    {
        $payrollQuery = DB::table('payrolls')
            ->join('payroll_periods', 'payroll_periods.id', '=', 'payrolls.payroll_period_id')
            ->join('users', 'users.id', '=', 'payrolls.user_id')
            ->leftJoin('employee_profiles', 'employee_profiles.user_id', '=', 'users.id')
            ->whereBetween('payroll_periods.starts_on', [$startsOn, $endsOn])
            ->when(! $isAdmin, fn (Builder $query) => $query->where('payrolls.user_id', $userId));

        $totals = (clone $payrollQuery)
            ->selectRaw('
                COUNT(*) as employee_count,
                COALESCE(SUM(payrolls.base_salary), 0) as base_total,
                COALESCE(SUM(COALESCE(payrolls.overtime_amount, 0) + COALESCE(payrolls.allowances, 0) + COALESCE(payrolls.bonus, 0)), 0) as additions_total,
                COALESCE(SUM(payrolls.deductions), 0) as deductions_total,
                COALESCE(SUM(payrolls.net_pay), 0) as net_total
            ')
            ->first();

        yield [
            'Ringkasan Penggajian',
            'Jumlah Karyawan',
            'Gaji Pokok Prorata (Rp)',
            'Tambahan (Rp)',
            'Potongan (Rp)',
            'Gaji Bersih (Rp)',
        ];
        yield [
            'Total Periode',
            (int) $totals->employee_count,
            (float) $totals->base_total,
            (float) $totals->additions_total,
            (float) $totals->deductions_total,
            (float) $totals->net_total,
        ];
        yield [];
        yield [
            'No.',
            'Periode Gaji',
            'Nomor Karyawan',
            'Nama Karyawan',
            'Jabatan',
            'Gaji Pokok Prorata (Rp)',
            'Lembur (Jam)',
            'Lembur (Rp)',
            'Tunjangan (Rp)',
            'Bonus (Rp)',
            'Potongan (Rp)',
            'Gaji Bersih (Rp)',
            'Status',
            'Dibayar Pada',
            'Metode Pembayaran',
            'Referensi',
        ];

        $payrolls = (clone $payrollQuery)
            ->select([
                'payrolls.id',
                'payroll_periods.name as period_name',
                'employee_profiles.employee_number',
                'users.name as employee_name',
                'employee_profiles.position',
                'payrolls.base_salary',
                'payrolls.overtime_hours',
                'payrolls.overtime_amount',
                'payrolls.allowances',
                'payrolls.bonus',
                'payrolls.deductions',
                'payrolls.net_pay',
                'payrolls.status',
            ])
            ->addSelect([
                'payment_date' => DB::table('payroll_payments')
                    ->select('paid_at')
                    ->whereColumn('payroll_id', 'payrolls.id')
                    ->orderByDesc('paid_at')
                    ->limit(1),
                'payment_method' => DB::table('payroll_payments')
                    ->select('method')
                    ->whereColumn('payroll_id', 'payrolls.id')
                    ->orderByDesc('paid_at')
                    ->limit(1),
                'payment_reference' => DB::table('payroll_payments')
                    ->select('reference')
                    ->whereColumn('payroll_id', 'payrolls.id')
                    ->orderByDesc('paid_at')
                    ->limit(1),
            ])
            ->orderBy('payroll_periods.starts_on')
            ->orderBy('users.name')
            ->cursor();

        $statusLabels = [
            'draft' => 'Draft',
            'review' => 'Perlu ditinjau',
            'ready' => 'Siap dibayar',
            'paid' => 'Dibayar',
        ];
        $paymentMethodLabels = [
            'cash' => 'Tunai',
            'bank_transfer' => 'Transfer bank',
            'e_wallet' => 'E-wallet',
            'other' => 'Lainnya',
        ];

        foreach ($payrolls as $index => $payroll) {
            yield [
                $index + 1,
                $payroll->period_name,
                $payroll->employee_number,
                $payroll->employee_name,
                $payroll->position,
                (float) $payroll->base_salary,
                (float) $payroll->overtime_hours,
                (float) $payroll->overtime_amount,
                (float) $payroll->allowances,
                (float) $payroll->bonus,
                (float) $payroll->deductions,
                (float) $payroll->net_pay,
                $statusLabels[$payroll->status] ?? $payroll->status,
                $payroll->payment_date ? Carbon::parse($payroll->payment_date)->locale('id')->translatedFormat('d M Y H:i') : null,
                $paymentMethodLabels[$payroll->payment_method] ?? null,
                $payroll->payment_reference,
            ];
        }
    }
}
