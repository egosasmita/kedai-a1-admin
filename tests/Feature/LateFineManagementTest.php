<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LateFineManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_configure_hourly_late_fine(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->get(route('admin.late-fines.index'))
            ->assertOk()
            ->assertSee('Denda keterlambatan per jam (Rp)')
            ->assertSee('data-money-input', false)
            ->assertSee('Setiap jam keterlambatan yang dimulai dihitung satu jam.');

        $this->patch(route('admin.late-fines.update'), ['late_fine_per_hour' => 35000])
            ->assertRedirect(route('admin.late-fines.index'))
            ->assertSessionHas('status', 'Pengaturan denda keterlambatan berhasil disimpan.');

        $this->assertDatabaseHas('settings', [
            'shop_name' => config('app.name'),
            'late_fine_per_hour' => 35000,
        ]);

        $this->from(route('admin.late-fines.index'))
            ->patch(route('admin.late-fines.update'), ['late_fine_per_hour' => -1])
            ->assertSessionHasErrors('late_fine_per_hour');
    }

    public function test_payroll_applies_configured_fine_per_started_late_hour(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->travelTo(today()->startOfMonth()->addDay()->setTime(12, 0));
        $employee = User::factory()->create(['is_admin' => false]);
        DB::table('settings')->insert([
            'shop_name' => 'Kedai A1',
            'late_fine_per_hour' => 25000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('employee_profiles')->insert([
            'user_id' => $employee->id,
            'position' => 'Barista',
            'employment_status' => 'active',
            'base_salary' => 3000000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $monthStart = today()->startOfMonth()->subMonthNoOverflow();
        $month = $monthStart->format('Y-m');
        foreach ([60, 61] as $index => $lateMinutes) {
            DB::table('attendances')->insert([
                'user_id' => $employee->id,
                'attendance_date' => $monthStart->copy()->addDays($index)->toDateString(),
                'status' => 'late',
                'late_minutes' => $lateMinutes,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($admin)
            ->post(route('admin.payroll.process'), ['month' => $month])
            ->assertRedirect(route('admin.payroll.index', ['month' => $month]));

        $payroll = DB::table('payrolls')->where('user_id', $employee->id)->first();
        $this->assertSame(75000.0, (float) $payroll->late_deduction);
        $this->assertSame(75000.0, (float) $payroll->deductions);
        $this->assertSame(2925000.0, (float) $payroll->net_pay);

        $this->get(route('admin.payroll.index', ['month' => $month, 'payroll' => $payroll->id]))
            ->assertOk()
            ->assertSee('Denda keterlambatan')
            ->assertSee('75.000');

        $this->post(route('admin.payroll.items.store', $payroll->id), [
            'month' => $month,
            'type' => 'deduction',
            'label' => 'Potongan manual',
            'amount' => 10000,
        ])->assertRedirect(route('admin.payroll.index', ['month' => $month, 'payroll' => $payroll->id]));

        $payroll = DB::table('payrolls')->where('id', $payroll->id)->first();
        $this->assertSame(85000.0, (float) $payroll->deductions);
        $this->assertSame(2915000.0, (float) $payroll->net_pay);
    }
}
