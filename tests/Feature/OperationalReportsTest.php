<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OperationalReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_download_stock_movements_and_current_low_stock_as_csv(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $employee = User::factory()->create(['is_admin' => false, 'name' => 'Pencatat Stok']);
        $startsOn = today()->startOfWeek(Carbon::MONDAY)->toDateString();
        $endsOn = today()->endOfWeek(Carbon::SUNDAY)->toDateString();
        $stockItemId = DB::table('stock_items')->insertGetId([
            'name' => 'Susu laporan',
            'sku' => 'SUSU-01',
            'unit' => 'liter',
            'quantity' => 1,
            'minimum_quantity' => 3,
            'unit_cost' => 18000,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('stock_transactions')->insert([
            [
                'stock_item_id' => $stockItemId,
                'recorded_by' => $employee->id,
                'type' => 'out',
                'quantity' => 1,
                'quantity_before' => 2,
                'quantity_after' => 1,
                'reference' => 'DALAM-PERIODE',
                'notes' => '=SUM(1,1)',
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'stock_item_id' => $stockItemId,
                'recorded_by' => $employee->id,
                'type' => 'in',
                'quantity' => 2,
                'quantity_before' => 0,
                'quantity_after' => 2,
                'reference' => 'LUAR-PERIODE',
                'notes' => null,
                'occurred_at' => today()->subDays(14),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.reports.download', [
                'report' => 'stock',
                'period' => 'weekly',
                'start_date' => $startsOn,
                'end_date' => $endsOn,
                'format' => 'csv',
            ]))
            ->assertOk()
            ->assertDownload("laporan-stok-{$startsOn}-sampai-{$endsOn}.csv");

        $csv = $response->streamedContent();
        $this->assertStringContainsString('Pergerakan stok', $csv);
        $this->assertStringContainsString('Stok rendah saat diunduh', $csv);
        $this->assertStringContainsString('DALAM-PERIODE', $csv);
        $this->assertStringContainsString("'=SUM(1,1)", $csv);
        $this->assertStringNotContainsString('LUAR-PERIODE', $csv);
        $this->assertStringContainsString('Susu laporan', $csv);
    }

    public function test_employee_can_download_only_own_attendance_and_payroll_reports(): void
    {
        $employee = User::factory()->create(['is_admin' => false, 'name' => 'Pegawai Pemilik']);
        $otherEmployee = User::factory()->create(['is_admin' => false, 'name' => 'Pegawai Lain']);
        $month = now()->format('Y-m');
        $startsOn = now()->startOfMonth();
        foreach ([$employee, $otherEmployee] as $user) {
            DB::table('employee_profiles')->insert([
                'user_id' => $user->id,
                'employee_number' => 'A1-'.$user->id,
                'position' => 'Barista',
                'employment_status' => 'active',
                'base_salary' => 3200000,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('attendances')->insert([
                'user_id' => $user->id,
                'attendance_date' => today()->toDateString(),
                'status' => 'present',
                'late_minutes' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $periodId = DB::table('payroll_periods')->insertGetId([
            'name' => $startsOn->locale('id')->translatedFormat('F Y'),
            'starts_on' => $startsOn->toDateString(),
            'ends_on' => $startsOn->copy()->endOfMonth()->toDateString(),
            'status' => 'paid',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        foreach ([[$employee, 3200000, 'MILIK-SAYA'], [$otherEmployee, 4500000, 'MILIK-ORANG-LAIN']] as [$user, $amount, $reference]) {
            $payrollId = DB::table('payrolls')->insertGetId([
                'payroll_period_id' => $periodId,
                'user_id' => $user->id,
                'base_salary' => $amount,
                'net_pay' => $amount,
                'status' => 'paid',
                'paid_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('payroll_payments')->insert([
                'payroll_id' => $payrollId,
                'amount' => $amount,
                'method' => 'bank_transfer',
                'reference' => $reference,
                'paid_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($employee)
            ->get(route('employee.reports.index'))
            ->assertOk()
            ->assertSee('Pilih jenis laporan')
            ->assertSee(route('employee.reports.index', ['report' => 'attendance']), false)
            ->assertDontSee('value="stock"', false);

        $this->get(route('employee.reports.index', ['report' => 'attendance']))
            ->assertOk()
            ->assertSee('Preview laporan absensi')
            ->assertSee('Tampilkan preview')
            ->assertSee('Ekspor CSV')
            ->assertSee('Ekspor Excel');

        $attendanceCsv = $this->get(route('employee.reports.download', [
            'report' => 'attendance',
            'period' => 'monthly',
            'month' => $month,
            'format' => 'csv',
        ]))
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('Pegawai Pemilik', $attendanceCsv);
        $this->assertStringNotContainsString('Pegawai Lain', $attendanceCsv);

        $payrollCsv = $this->get(route('employee.reports.download', [
            'report' => 'payroll',
            'period' => 'monthly',
            'month' => $month,
            'format' => 'csv',
        ]))
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('Pegawai Pemilik', $payrollCsv);
        $this->assertStringContainsString('MILIK-SAYA', $payrollCsv);
        $this->assertStringNotContainsString('Pegawai Lain', $payrollCsv);
        $this->assertStringNotContainsString('MILIK-ORANG-LAIN', $payrollCsv);

        $this->get(route('employee.reports.download', [
            'report' => 'stock',
            'period' => 'monthly',
            'month' => $month,
            'format' => 'csv',
        ]))->assertRedirect()->assertSessionHasErrors('report');
    }

    public function test_reports_page_offers_download_formats_and_xlsx_is_a_valid_workbook(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $employee = User::factory()->create(['is_admin' => false, 'name' => 'Karyawan Tahunan']);
        DB::table('attendances')->insert([
            'user_id' => $employee->id,
            'attendance_date' => today()->toDateString(),
            'status' => 'late',
            'late_minutes' => 5,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.reports.index'))
            ->assertOk()
            ->assertSee('Pilih jenis laporan')
            ->assertSee(route('admin.reports.index', ['report' => 'stock']), false)
            ->assertSee('Laporan')
            ->assertDontSee('Ekspor CSV')
            ->assertDontSee('Pengaturan');

        $this->get(route('admin.reports.index', [
            'report' => 'attendance',
            'period' => 'yearly',
            'year' => now()->year,
        ]))
            ->assertOk()
            ->assertSee('Preview laporan absensi')
            ->assertSee('Tahunan · tahun')
            ->assertSee('Karyawan Tahunan')
            ->assertSee('Ekspor Excel');

        $response = $this->get(route('admin.reports.download', [
            'report' => 'attendance',
            'period' => 'yearly',
            'year' => now()->year,
            'format' => 'xlsx',
        ]))
            ->assertOk()
            ->assertDownload('laporan-absensi-'.now()->year.'.xlsx');

        $path = $response->baseResponse->getFile()->getPathname();
        $workbook = new \ZipArchive;
        $this->assertTrue($workbook->open($path));
        $worksheet = $workbook->getFromName('xl/worksheets/sheet1.xml');
        $this->assertIsString($worksheet);
        $this->assertStringContainsString('Karyawan Tahunan', $worksheet);
        $workbook->close();
        unlink($path);
    }
}
