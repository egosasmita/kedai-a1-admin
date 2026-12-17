<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PayrollReceiptTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_print_a_paid_payroll_receipt(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $employee = User::factory()->create(['name' => 'Ayu Lestari', 'is_admin' => false]);
        $payrollId = $this->createPaidPayroll($employee, 'BANK-REF-01');

        $this->actingAs($admin)
            ->get(route('admin.payroll.receipt', $payrollId))
            ->assertOk()
            ->assertSee(asset('logokedaia1.png'), false)
            ->assertSee('KUITANSI PEMBAYARAN GAJI')
            ->assertSee('Ayu Lestari')
            ->assertSee('BANK-REF-01')
            ->assertSee('Rp 3.000.000');

        $this->get(route('admin.payroll.index', [
            'month' => now()->format('Y-m'),
            'payroll' => $payrollId,
        ]))
            ->assertOk()
            ->assertSee(route('admin.payroll.receipt', $payrollId), false);
    }

    public function test_employee_can_only_print_their_own_paid_payroll_receipt(): void
    {
        $employee = User::factory()->create(['name' => 'Ayu Lestari', 'is_admin' => false]);
        $otherEmployee = User::factory()->create(['name' => 'Budi Santoso', 'is_admin' => false]);
        $periodId = $this->createPeriod();
        $ownPayrollId = $this->createPaidPayroll($employee, periodId: $periodId);
        $otherPayrollId = $this->createPaidPayroll($otherEmployee, periodId: $periodId);

        $this->actingAs($employee)
            ->get(route('employee.payroll.receipt', $ownPayrollId))
            ->assertOk()
            ->assertSee('Ayu Lestari')
            ->assertDontSee('Budi Santoso');

        $this->get(route('employee.payroll.history'))
            ->assertOk()
            ->assertSee(route('employee.payroll.receipt', $ownPayrollId), false)
            ->assertDontSee(route('employee.payroll.receipt', $otherPayrollId), false);

        $this->get(route('employee.payroll.receipt', $otherPayrollId))->assertNotFound();
        $this->get(route('admin.payroll.receipt', $ownPayrollId))->assertForbidden();
    }

    public function test_unpaid_payroll_does_not_have_a_receipt(): void
    {
        $employee = User::factory()->create(['is_admin' => false]);
        $periodId = $this->createPeriod();
        $payrollId = DB::table('payrolls')->insertGetId([
            'payroll_period_id' => $periodId,
            'user_id' => $employee->id,
            'base_salary' => 3000000,
            'net_pay' => 3000000,
            'status' => 'ready',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($employee)
            ->get(route('employee.payroll.receipt', $payrollId))
            ->assertNotFound();
    }

    private function createPaidPayroll(User $employee, ?string $reference = null, ?int $periodId = null): int
    {
        $periodId ??= $this->createPeriod();
        $paidAt = now();
        $payrollId = DB::table('payrolls')->insertGetId([
            'payroll_period_id' => $periodId,
            'user_id' => $employee->id,
            'attendance_days' => 20,
            'absence_days' => 0,
            'absence_deduction' => 0,
            'base_salary' => 3000000,
            'net_pay' => 3000000,
            'status' => 'paid',
            'paid_at' => $paidAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('payroll_payments')->insert([
            'payroll_id' => $payrollId,
            'amount' => 3000000,
            'method' => 'bank_transfer',
            'reference' => $reference,
            'paid_at' => $paidAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $payrollId;
    }

    private function createPeriod(): int
    {
        $start = now()->startOfMonth();

        return DB::table('payroll_periods')->insertGetId([
            'name' => $start->locale('id')->translatedFormat('F Y'),
            'starts_on' => $start->toDateString(),
            'ends_on' => $start->copy()->endOfMonth()->toDateString(),
            'status' => 'paid',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
