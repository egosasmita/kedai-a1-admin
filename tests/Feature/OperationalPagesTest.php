<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OperationalPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_operational_pages_render_for_admin(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->get(route('admin.stock.index'))
            ->assertOk()
            ->assertSee('aria-label="Navigasi admin"', false)
            ->assertSee(asset('logokedaia1.png'), false)
            ->assertDontSee('data-sidebar-scroll', false)
            ->assertDontSee('admin-sidebar-navigation-scroll')
            ->assertSee('Daftar bahan baku')
            ->assertSee('Rekap stok')
            ->assertSee('ops-history-card ops-full-width-card', false)
            ->assertDontSee('ops-two-column', false)
            ->assertDontSee('ops-stats', false);

        $this->get(route('admin.employees.index'))
            ->assertOk()
            ->assertSee('Daftar karyawan')
            ->assertSee('data-dialog-open="employee-create-dialog"', false)
            ->assertSee('<dialog class="ops-dialog"', false)
            ->assertDontSee('employee-workspace', false)
            ->assertDontSee('ops-stats', false);

        $this->get(route('admin.attendance.index'))
            ->assertOk()
            ->assertSee('Rekap harian')
            ->assertSee('Export CSV')
            ->assertSee('ops-month-card ops-full-width-card', false)
            ->assertDontSee('attendance-workspace', false);

        $this->get(route('admin.payroll.index'))
            ->assertOk()
            ->assertSee('Daftar penggajian')
            ->assertDontSee('payroll-workspace', false)
            ->assertDontSee('ops-stats', false);
    }

    public function test_admin_can_export_monthly_attendance_summary_as_csv(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $employee = User::factory()->create([
            'is_admin' => false,
            'name' => 'Karyawan CSV',
        ]);
        $month = now()->format('Y-m');
        $startOfMonth = now()->startOfMonth();

        DB::table('employee_profiles')->insert([
            'user_id' => $employee->id,
            'employee_number' => 'A1-CSV-001',
            'position' => 'Kasir',
            'employment_status' => 'active',
            'base_salary' => 3200000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('attendances')->insert([
            [
                'user_id' => $employee->id,
                'attendance_date' => $startOfMonth->copy()->addDay()->toDateString(),
                'status' => 'present',
                'late_minutes' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'user_id' => $employee->id,
                'attendance_date' => $startOfMonth->copy()->addDays(2)->toDateString(),
                'status' => 'late',
                'late_minutes' => 12,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'user_id' => $employee->id,
                'attendance_date' => $startOfMonth->copy()->addDays(3)->toDateString(),
                'status' => 'absent',
                'late_minutes' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.attendance.export', ['month' => $month]))
            ->assertOk()
            ->assertDownload('rekap-absensi-'.$month.'.csv');

        $csv = $response->streamedContent();
        $this->assertStringContainsString('A1-CSV-001', $csv);
        $this->assertStringContainsString('Karyawan CSV', $csv);
        $this->assertStringContainsString('Hadir Tepat Waktu', $csv);
        $this->assertStringContainsString('66.7%', $csv);
    }

    public function test_admin_can_review_employee_attendance_photo_and_location(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['is_admin' => true]);
        $employee = User::factory()->create([
            'is_admin' => false,
            'name' => 'Karyawan Bukti',
        ]);
        $photoPath = "attendance/{$employee->id}/check-in.jpg";
        $photoContents = 'private attendance image';
        Storage::disk('local')->put($photoPath, $photoContents);
        $attendanceId = DB::table('attendances')->insertGetId([
            'user_id' => $employee->id,
            'attendance_date' => today()->toDateString(),
            'check_in_at' => now(),
            'check_in_photo_path' => $photoPath,
            'check_in_latitude' => '-7.8161200',
            'check_in_longitude' => '112.0115000',
            'check_in_location_accuracy' => '12.50',
            'status' => 'present',
            'late_minutes' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.attendance.index'))
            ->assertOk()
            ->assertSee('BUKTI ABSENSI')
            ->assertSee('Lihat bukti')
            ->assertSee('id="attendance-proof-dialog-'.$attendanceId.'"', false)
            ->assertSee('Absen masuk')
            ->assertSee('Buka di Google Maps')
            ->assertSee('-7.816120, 112.011500');

        $this->get(route('admin.attendance.proof', [
            'attendance' => $attendanceId,
            'type' => 'check-in',
        ]))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertStreamedContent($photoContents);

        $this->actingAs($employee)
            ->get(route('admin.attendance.proof', [
                'attendance' => $attendanceId,
                'type' => 'check-in',
            ]))
            ->assertForbidden();
    }

    public function test_employee_creation_validation_reopens_the_dialog(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)
            ->from(route('admin.employees.index'))
            ->post(route('admin.employees.store'), [])
            ->assertRedirect(route('admin.employees.index'))
            ->assertSessionHasErrors(['name', 'email', 'position', 'base_salary', 'password']);

        $this->get(route('admin.employees.index'))
            ->assertOk()
            ->assertSee('data-open-on-load', false);
    }

    public function test_payroll_page_renders_for_a_period_without_payroll_rows(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $startsOn = now()->startOfMonth()->toDateString();
        DB::table('payroll_periods')->insert([
            'name' => now()->locale('id')->translatedFormat('F Y'),
            'starts_on' => $startsOn,
            'ends_on' => now()->endOfMonth()->toDateString(),
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.payroll.index', ['month' => now()->format('Y-m')]))
            ->assertOk()
            ->assertSee('Belum ada perhitungan gaji')
            ->assertDontSee('ops-stats', false);
    }

    public function test_stock_item_and_transactions_keep_quantity_consistent(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)
            ->post(route('admin.stock.items.store'), [
                'name' => 'Susu segar',
                'unit' => 'liter',
                'quantity' => 5,
                'minimum_quantity' => 2,
                'unit_cost' => 18000,
            ])
            ->assertRedirect(route('admin.stock.index'));

        $item = DB::table('stock_items')->where('name', 'Susu segar')->first();
        $this->assertSame(5.0, (float) $item->quantity);
        $this->assertDatabaseHas('stock_transactions', [
            'stock_item_id' => $item->id,
            'type' => 'in',
            'quantity_after' => 5,
        ]);

        $this->post(route('admin.stock.transactions.store'), [
            'stock_item_id' => $item->id,
            'type' => 'out',
            'quantity' => 2,
        ])->assertRedirect(route('admin.stock.index'));

        $this->assertSame(3.0, (float) DB::table('stock_items')->where('id', $item->id)->value('quantity'));

        $this->post(route('admin.stock.transactions.store'), [
            'stock_item_id' => $item->id,
            'type' => 'adjustment',
            'quantity' => 0,
        ])->assertRedirect(route('admin.stock.index'));

        $this->assertSame(0.0, (float) DB::table('stock_items')->where('id', $item->id)->value('quantity'));

        $this->from(route('admin.stock.index'))
            ->post(route('admin.stock.transactions.store'), [
                'stock_item_id' => $item->id,
                'type' => 'out',
                'quantity' => 4,
            ])
            ->assertSessionHasErrors('quantity');

        $this->assertSame(0.0, (float) DB::table('stock_items')->where('id', $item->id)->value('quantity'));
    }

    public function test_admin_can_view_a_filtered_stock_report_and_inventory_summary(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $milkId = DB::table('stock_items')->insertGetId([
            'name' => 'Susu laporan',
            'sku' => 'MILK-REPORT',
            'unit' => 'liter',
            'quantity' => 3,
            'minimum_quantity' => 2,
            'unit_cost' => 100,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('stock_items')->insert([
            'name' => 'Kopi tidak dipilih',
            'unit' => 'kg',
            'quantity' => 0,
            'minimum_quantity' => 1,
            'unit_cost' => 200,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('stock_transactions')->insert([
            [
                'stock_item_id' => $milkId,
                'recorded_by' => $admin->id,
                'type' => 'in',
                'quantity' => 5,
                'quantity_before' => 0,
                'quantity_after' => 5,
                'reference' => 'Nota A1',
                'occurred_at' => now()->subHour(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'stock_item_id' => $milkId,
                'recorded_by' => $admin->id,
                'type' => 'out',
                'quantity' => 2,
                'quantity_before' => 5,
                'quantity_after' => 3,
                'reference' => 'Pemakaian',
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->actingAs($admin)
            ->get(route('admin.stock.report', [
                'start_date' => today()->toDateString(),
                'end_date' => today()->toDateString(),
                'stock_item_id' => $milkId,
            ]))
            ->assertOk()
            ->assertSee('Persediaan saat ini')
            ->assertSee('Susu laporan')
            ->assertSee('Rp 300')
            ->assertSee('Nota A1')
            ->assertSee('Transaksi masuk · periode')
            ->assertSee('Transaksi keluar · periode')
            ->assertViewHas('inventory', fn ($inventory) => $inventory->count() === 1 && $inventory->first()->id === $milkId)
            ->assertViewHas('movementSummary', fn ($summary) => (int) $summary->in_count === 1 && (int) $summary->out_count === 1);
    }

    public function test_admin_can_create_employee_account_and_profile(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $shiftId = DB::table('shifts')->insertGetId([
            'name' => 'Shift Barista',
            'starts_at' => '07:00:00',
            'ends_at' => '15:00:00',
            'is_active' => true,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->actingAs($admin)
            ->post(route('admin.employees.store'), [
                'name' => 'Ayu Lestari',
                'email' => 'ayu@example.test',
                'password' => 'KedaiA1Secure123',
                'password_confirmation' => 'KedaiA1Secure123',
                'employee_number' => 'A1-001',
                'whatsapp_phone' => '0812 3456 7890',
                'position' => 'Barista',
                'shift_id' => $shiftId,
                'hired_at' => today()->toDateString(),
                'base_salary' => 3500000,
            ])
            ->assertRedirect(route('admin.employees.index'));

        $employee = User::where('email', 'ayu@example.test')->firstOrFail();
        $this->assertFalse($employee->is_admin);
        $this->assertTrue(password_verify('KedaiA1Secure123', $employee->password));
        $this->assertDatabaseHas('employee_profiles', [
            'user_id' => $employee->id,
            'employee_number' => 'A1-001',
            'whatsapp_phone' => '081234567890',
            'position' => 'Barista',
            'shift_id' => $shiftId,
            'base_salary' => 3500000,
            'employment_status' => 'active',
        ]);

        $otherShiftId = DB::table('shifts')->insertGetId([
            'name' => 'Shift Barista Sore',
            'starts_at' => '15:00:00',
            'ends_at' => '23:00:00',
            'is_active' => true,
            'sort_order' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->patch(route('admin.employees.shift.update', $employee->id), ['shift_id' => $otherShiftId])
            ->assertRedirect(route('admin.employees.index'));
        $this->assertDatabaseHas('employee_profiles', [
            'user_id' => $employee->id,
            'shift_id' => $otherShiftId,
        ]);
        $this->actingAs($admin)
            ->get(route('admin.employees.index'))
            ->assertOk()
            ->assertSee('data-dialog-open="employee-edit-dialog-'.$employee->id.'"', false)
            ->assertSee('employment_status', false);
    }

    public function test_admin_can_edit_employee_profile_status_and_salary_without_changing_password(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $employee = User::factory()->create(['is_admin' => false, 'name' => 'Ayu Lama']);
        $shiftId = DB::table('shifts')->insertGetId([
            'name' => 'Shift Pagi',
            'starts_at' => '07:00:00',
            'ends_at' => '15:00:00',
            'is_active' => true,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('employee_profiles')->insert([
            'user_id' => $employee->id,
            'employee_number' => 'A1-OLD',
            'position' => 'Kasir',
            'shift_id' => $shiftId,
            'hired_at' => today()->subMonth()->toDateString(),
            'base_salary' => 3000000,
            'employment_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $originalPassword = $employee->password;

        $this->actingAs($admin)
            ->patch(route('admin.employees.update', $employee->id), [
                'employee_id' => $employee->id,
                'name' => 'Ayu Lestari',
                'email' => $employee->email,
                'employee_number' => 'A1-NEW',
                'position' => 'Barista Senior',
                'shift_id' => $shiftId,
                'hired_at' => today()->subMonth()->toDateString(),
                'base_salary' => 4200000,
                'employment_status' => 'inactive',
                'password' => '',
                'password_confirmation' => '',
            ])
            ->assertRedirect(route('admin.employees.index'))
            ->assertSessionHas('status', 'Data karyawan berhasil diperbarui.');

        $this->assertDatabaseHas('users', [
            'id' => $employee->id,
            'name' => 'Ayu Lestari',
            'email' => $employee->email,
        ]);
        $this->assertDatabaseHas('employee_profiles', [
            'user_id' => $employee->id,
            'employee_number' => 'A1-NEW',
            'position' => 'Barista Senior',
            'shift_id' => $shiftId,
            'base_salary' => 4200000,
            'employment_status' => 'inactive',
        ]);
        $this->assertSame($originalPassword, $employee->fresh()->password);
    }

    public function test_admin_can_record_check_in_and_check_out(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $employee = User::factory()->create(['is_admin' => false, 'name' => 'Fajar Nugraha']);
        DB::table('employee_profiles')->insert([
            'user_id' => $employee->id,
            'position' => 'Kasir',
            'employment_status' => 'active',
            'base_salary' => 3000000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $shiftId = DB::table('shifts')->insertGetId([
            'name' => 'Shift Hari Ini',
            'starts_at' => now()->subHour()->format('H:i:s'),
            'ends_at' => now()->addHours(4)->format('H:i:s'),
            'is_active' => true,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('employee_profiles')->where('user_id', $employee->id)->update(['shift_id' => $shiftId]);

        $this->actingAs($admin)
            ->post(route('admin.attendance.check-in'), [
                'user_id' => $employee->id,
                'shift_id' => $shiftId,
            ])
            ->assertRedirect(route('admin.attendance.index'));

        $attendance = DB::table('attendances')->where('user_id', $employee->id)->first();
        $this->assertSame($shiftId, (int) $attendance->shift_id);
        $this->assertContains($attendance->status, ['present', 'late']);

        $this->post(route('admin.attendance.check-out'), ['user_id' => $employee->id])
            ->assertRedirect(route('admin.attendance.index'));

        $this->assertNotNull(DB::table('attendances')->where('id', $attendance->id)->value('check_out_at'));
    }

    public function test_attendance_respects_shift_windows_and_fifteen_minute_grace(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $employee = User::factory()->create(['is_admin' => false]);
        $onTimeEmployee = User::factory()->create(['is_admin' => false]);
        $shiftId = DB::table('shifts')->insertGetId([
            'name' => 'Shift Tetap',
            'starts_at' => '07:00:00',
            'ends_at' => '15:00:00',
            'is_active' => true,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('employee_profiles')->insert([
            'user_id' => $employee->id,
            'position' => 'Barista',
            'shift_id' => $shiftId,
            'employment_status' => 'active',
            'base_salary' => 3000000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('employee_profiles')->insert([
            'user_id' => $onTimeEmployee->id,
            'position' => 'Barista',
            'shift_id' => $shiftId,
            'employment_status' => 'active',
            'base_salary' => 3000000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin);
        $this->travelTo(today()->setTime(6, 44, 59));
        $this->post(route('admin.attendance.check-in'), ['user_id' => $employee->id])
            ->assertSessionHasErrors('user_id');
        $this->assertDatabaseCount('attendances', 0);

        $this->travelTo(today()->setTime(7, 15));
        $this->get(route('admin.attendance.index'))->assertOk();
        $this->post(route('admin.attendance.check-in'), ['user_id' => $onTimeEmployee->id])
            ->assertRedirect(route('admin.attendance.index'));
        $onTimeAttendance = DB::table('attendances')->where('user_id', $onTimeEmployee->id)->first();
        $this->assertSame('present', $onTimeAttendance->status);
        $this->assertSame(0, (int) $onTimeAttendance->late_minutes);

        $this->travelTo(today()->setTime(7, 16));
        $this->post(route('admin.attendance.check-in'), ['user_id' => $employee->id])
            ->assertRedirect(route('admin.attendance.index'));
        $attendance = DB::table('attendances')->where('user_id', $employee->id)->first();
        $this->assertSame('late', $attendance->status);
        $this->assertSame(16, (int) $attendance->late_minutes);

        $this->travelTo(today()->setTime(15, 16));
        $this->post(route('admin.attendance.check-out'), ['user_id' => $employee->id])
            ->assertSessionHasErrors('user_id');
        $this->assertNull(DB::table('attendances')->where('id', $attendance->id)->value('check_out_at'));

        $this->travelTo(today()->setTime(15, 15));
        $this->post(route('admin.attendance.check-out'), ['user_id' => $employee->id])
            ->assertRedirect(route('admin.attendance.index'));
        $this->assertNotNull(DB::table('attendances')->where('id', $attendance->id)->value('check_out_at'));
    }

    public function test_admin_can_calculate_adjust_and_payroll_for_active_employee(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->travelTo(today()->startOfMonth()->addDay()->setTime(12, 0));
        $monthStart = today()->startOfMonth()->subMonthNoOverflow();
        $employee = User::factory()->create(['is_admin' => false, 'name' => 'Nadia Putri']);
        DB::table('employee_profiles')->insert([
            'user_id' => $employee->id,
            'position' => 'Kasir',
            'whatsapp_phone' => '081234567890',
            'employment_status' => 'active',
            'base_salary' => 3200000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('attendances')->insert([
            'user_id' => $employee->id,
            'attendance_date' => $monthStart->toDateString(),
            'check_in_at' => $monthStart->copy()->setTime(9, 0)->toDateTimeString(),
            'status' => 'present',
            'late_minutes' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $month = $monthStart->format('Y-m');

        $this->actingAs($admin)
            ->post(route('admin.payroll.process'), ['month' => $month])
            ->assertRedirect(route('admin.payroll.index', ['month' => $month]));

        $payroll = DB::table('payrolls')->where('user_id', $employee->id)->first();
        $this->assertNotNull($payroll);
        $this->assertSame(1, (int) $payroll->attendance_days);
        $this->assertSame(3200000.0, (float) $payroll->net_pay);

        $this->get(route('admin.payroll.index', ['month' => $month, 'payroll' => $payroll->id]))
            ->assertOk()
            ->assertSee('data-open-on-load', false)
            ->assertSee('Rincian gaji')
            ->assertSee('Potongan absensi (0 hari alpha)')
            ->assertSee('Tarif harian ('.$monthStart->daysInMonth.' hari kalender)');

        $this->post(route('admin.payroll.items.store', $payroll->id), [
            'month' => $month,
            'type' => 'allowance',
            'label' => 'Tunjangan transport',
            'amount' => 150000,
        ])->assertRedirect(route('admin.payroll.index', ['month' => $month, 'payroll' => $payroll->id]));

        $payroll = DB::table('payrolls')->where('id', $payroll->id)->first();
        $this->assertSame(3350000.0, (float) $payroll->net_pay);

        config(['services.fonnte.token' => 'test-fonnte-token']);
        Http::fake([
            'https://api.fonnte.com/send' => Http::response(['status' => true], 200),
        ]);
        $this->post(route('admin.payroll.pay', $payroll->id), [
            'method' => 'bank_transfer',
            'reference' => 'TRX-001',
        ])
            ->assertRedirect(route('admin.payroll.index', ['month' => $month, 'payroll' => $payroll->id]))
            ->assertSessionHas('status', 'Pembayaran gaji berhasil dicatat dan diteruskan ke Fonnte.');

        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === 'https://api.fonnte.com/send'
            && $request->hasHeader('Authorization', 'test-fonnte-token')
            && str_contains($request->body(), '081234567890')
            && str_contains($request->body(), '3.350.000')
            && str_contains($request->body(), 'telah dibayar')
            && ! str_contains($request->body(), 'telah dicatat'));
        $this->assertDatabaseHas('payrolls', ['id' => $payroll->id, 'status' => 'paid']);
        $this->assertDatabaseHas('payroll_periods', ['starts_on' => $month.'-01', 'status' => 'paid']);
        $this->assertDatabaseHas('payroll_payments', [
            'payroll_id' => $payroll->id,
            'amount' => 3350000,
            'reference' => 'TRX-001',
        ]);
    }

    public function test_payroll_cannot_be_calculated_or_paid_before_period_end(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->travelTo(today()->startOfMonth()->addDays(10)->setTime(12, 0));
        $monthStart = today()->startOfMonth();
        $month = $monthStart->format('Y-m');

        $this->actingAs($admin)
            ->from(route('admin.payroll.index', ['month' => $month]))
            ->post(route('admin.payroll.process'), ['month' => $month])
            ->assertSessionHasErrors('month');

        $periodId = DB::table('payroll_periods')->insertGetId([
            'name' => $monthStart->locale('id')->translatedFormat('F Y'),
            'starts_on' => $monthStart->toDateString(),
            'ends_on' => $monthStart->copy()->endOfMonth()->toDateString(),
            'status' => 'calculated',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $payrollIds = [];
        foreach (['review', 'ready'] as $status) {
            $employee = User::factory()->create(['is_admin' => false]);
            $payrollIds[] = DB::table('payrolls')->insertGetId([
                'payroll_period_id' => $periodId,
                'user_id' => $employee->id,
                'net_pay' => 3200000,
                'status' => $status,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->from(route('admin.payroll.index', ['month' => $month]))
            ->post(route('admin.payroll.pay', $payrollIds[0]), ['method' => 'cash'])
            ->assertSessionHasErrors('method');
        $this->from(route('admin.payroll.index', ['month' => $month]))
            ->post(route('admin.payroll.pay-all'), ['month' => $month, 'method' => 'cash'])
            ->assertSessionHasErrors('month');

        $this->assertDatabaseCount('payroll_payments', 0);
        $this->assertDatabaseHas('payrolls', ['id' => $payrollIds[0], 'status' => 'review']);
        $this->assertDatabaseHas('payrolls', ['id' => $payrollIds[1], 'status' => 'ready']);
    }

    public function test_payroll_calculation_excludes_employees_hired_after_the_period(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->travelTo(today()->startOfMonth()->addDay()->setTime(12, 0));
        $monthStart = today()->startOfMonth()->subMonthNoOverflow();
        $monthEnd = $monthStart->copy()->endOfMonth();
        $month = $monthStart->format('Y-m');

        $periodId = DB::table('payroll_periods')->insertGetId([
            'name' => $monthStart->locale('id')->translatedFormat('F Y'),
            'starts_on' => $monthStart->toDateString(),
            'ends_on' => $monthEnd->toDateString(),
            'status' => 'calculated',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $eligibleEmployee = User::factory()->create(['is_admin' => false, 'name' => 'Karyawan Periode']);
        DB::table('employee_profiles')->insert([
            'user_id' => $eligibleEmployee->id,
            'position' => 'Barista',
            'hired_at' => $monthEnd->toDateString(),
            'employment_status' => 'active',
            'base_salary' => 3200000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $futureEmployee = User::factory()->create(['is_admin' => false, 'name' => 'Karyawan Baru']);
        DB::table('employee_profiles')->insert([
            'user_id' => $futureEmployee->id,
            'position' => 'Barista',
            'hired_at' => $monthEnd->copy()->addDay()->toDateString(),
            'employment_status' => 'active',
            'base_salary' => 3500000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $stalePayrollId = DB::table('payrolls')->insertGetId([
            'payroll_period_id' => $periodId,
            'user_id' => $futureEmployee->id,
            'base_salary' => 3500000,
            'net_pay' => 3500000,
            'status' => 'review',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->from(route('admin.payroll.index', ['month' => $month]))
            ->post(route('admin.payroll.pay', $stalePayrollId), ['method' => 'cash'])
            ->assertSessionHasErrors('method');

        $this->post(route('admin.payroll.process'), ['month' => $month])
            ->assertRedirect(route('admin.payroll.index', ['month' => $month]));

        $this->assertDatabaseMissing('payrolls', ['id' => $stalePayrollId]);
        $this->assertDatabaseHas('payrolls', [
            'payroll_period_id' => $periodId,
            'user_id' => $eligibleEmployee->id,
        ]);
        $this->assertSame(
            1,
            DB::table('payrolls')->where('payroll_period_id', $periodId)->count(),
        );
        $this->assertDatabaseCount('payroll_payments', 0);
    }

    public function test_payroll_prorates_salary_from_mid_month_hire_date(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->travelTo(now()->setDate(2024, 3, 1)->setTime(12, 0));
        $employee = User::factory()->create(['is_admin' => false, 'name' => 'Karyawan Februari']);
        DB::table('employee_profiles')->insert([
            'user_id' => $employee->id,
            'position' => 'Barista',
            'hired_at' => '2024-02-15',
            'employment_status' => 'active',
            'base_salary' => 2900000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        foreach ([
            ['attendance_date' => '2024-02-14', 'status' => 'present'],
            ['attendance_date' => '2024-02-15', 'status' => 'present'],
            ['attendance_date' => '2024-02-29', 'status' => 'absent'],
        ] as $attendance) {
            DB::table('attendances')->insert([
                'user_id' => $employee->id,
                ...$attendance,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($admin)
            ->post(route('admin.payroll.process'), ['month' => '2024-02'])
            ->assertRedirect(route('admin.payroll.index', ['month' => '2024-02']));

        $payroll = DB::table('payrolls')->where('user_id', $employee->id)->first();
        $this->assertSame(1500000.0, (float) $payroll->base_salary);
        $this->assertSame(1, (int) $payroll->attendance_days);
        $this->assertSame(1, (int) $payroll->absence_days);
        $this->assertSame(100000.0, (float) $payroll->absence_deduction);
        $this->assertSame(1400000.0, (float) $payroll->net_pay);

        $this->get(route('admin.payroll.index', ['month' => '2024-02', 'payroll' => $payroll->id]))
            ->assertOk()
            ->assertSee('Gaji bulanan')
            ->assertSee('Gaji pokok prorata (15 dari 29 hari)');
    }

    public function test_payroll_is_recorded_when_fonnte_rejects_notification(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->travelTo(today()->startOfMonth()->addDay()->setTime(12, 0));
        $employee = User::factory()->create(['is_admin' => false, 'name' => 'Nadia Putri']);
        DB::table('employee_profiles')->insert([
            'user_id' => $employee->id,
            'position' => 'Kasir',
            'whatsapp_phone' => '081234567890',
            'employment_status' => 'active',
            'base_salary' => 3200000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $startsOn = today()->startOfMonth()->subMonthNoOverflow();
        $periodId = DB::table('payroll_periods')->insertGetId([
            'name' => $startsOn->locale('id')->translatedFormat('F Y'),
            'starts_on' => $startsOn->toDateString(),
            'ends_on' => $startsOn->copy()->endOfMonth()->toDateString(),
            'status' => 'calculated',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $payrollId = DB::table('payrolls')->insertGetId([
            'payroll_period_id' => $periodId,
            'user_id' => $employee->id,
            'net_pay' => 3200000,
            'status' => 'review',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        config(['services.fonnte.token' => 'test-fonnte-token']);
        Http::fake([
            'https://api.fonnte.com/send' => Http::response(['status' => false], 200),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.payroll.pay', $payrollId), ['method' => 'bank_transfer'])
            ->assertRedirect(route('admin.payroll.index', [
                'month' => $startsOn->format('Y-m'),
                'payroll' => $payrollId,
            ]))
            ->assertSessionHas(
                'status',
                'Pembayaran gaji berhasil dicatat, tetapi notifikasi WhatsApp tidak terkirim: Fonnte menolak pesan atau terjadi kesalahan.',
            );

        $this->assertDatabaseHas('payrolls', ['id' => $payrollId, 'status' => 'paid']);
        $this->assertDatabaseCount('payroll_payments', 1);
    }

    public function test_admin_can_pay_all_ready_payrolls_with_one_selected_method(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->travelTo(today()->startOfMonth()->addDay()->setTime(12, 0));
        $startsOn = today()->startOfMonth()->subMonthNoOverflow();
        $month = $startsOn->format('Y-m');
        $periodId = DB::table('payroll_periods')->insertGetId([
            'name' => $startsOn->locale('id')->translatedFormat('F Y'),
            'starts_on' => $startsOn->toDateString(),
            'ends_on' => $startsOn->copy()->endOfMonth()->toDateString(),
            'status' => 'calculated',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $payrollIds = [];
        foreach ([
            ['name' => 'Karyawan Review', 'phone' => '628111111111', 'status' => 'review', 'amount' => 3200000],
            ['name' => 'Karyawan Siap', 'phone' => '628222222222', 'status' => 'ready', 'amount' => 3500000],
            ['name' => 'Karyawan Draft', 'phone' => '628333333333', 'status' => 'draft', 'amount' => 2800000],
        ] as $employeeData) {
            $employee = User::factory()->create([
                'name' => $employeeData['name'],
                'is_admin' => false,
            ]);
            DB::table('employee_profiles')->insert([
                'user_id' => $employee->id,
                'position' => 'Karyawan',
                'whatsapp_phone' => $employeeData['phone'],
                'employment_status' => 'active',
                'base_salary' => $employeeData['amount'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $payrollIds[$employeeData['status']] = DB::table('payrolls')->insertGetId([
                'payroll_period_id' => $periodId,
                'user_id' => $employee->id,
                'base_salary' => $employeeData['amount'],
                'net_pay' => $employeeData['amount'],
                'status' => $employeeData['status'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        config(['services.fonnte.token' => 'test-fonnte-token']);
        Http::fake([
            'https://api.fonnte.com/send' => Http::response(['status' => true], 200),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.payroll.index', ['month' => $month]))
            ->assertOk()
            ->assertSee(route('admin.payroll.pay-all'), false)
            ->assertSee('Konfirmasi semua pembayaran');

        $this->post(route('admin.payroll.pay-all'), [
            'month' => $month,
            'method' => 'e_wallet',
        ])
            ->assertRedirect(route('admin.payroll.index', ['month' => $month]))
            ->assertSessionHas(
                'status',
                'Pembayaran massal berhasil dicatat untuk 2 karyawan melalui e-wallet. Notifikasi WhatsApp diteruskan ke Fonnte untuk 2 dari 2 karyawan.',
            );

        $this->assertDatabaseHas('payrolls', ['id' => $payrollIds['review'], 'status' => 'paid']);
        $this->assertDatabaseHas('payrolls', ['id' => $payrollIds['ready'], 'status' => 'paid']);
        $this->assertDatabaseHas('payrolls', ['id' => $payrollIds['draft'], 'status' => 'draft']);
        $this->assertDatabaseHas('payroll_payments', [
            'payroll_id' => $payrollIds['review'],
            'method' => 'e_wallet',
            'amount' => 3200000,
        ]);
        $this->assertDatabaseHas('payroll_payments', [
            'payroll_id' => $payrollIds['ready'],
            'method' => 'e_wallet',
            'amount' => 3500000,
        ]);
        $this->assertDatabaseCount('payroll_payments', 2);
        Http::assertSentCount(2);
        Http::assertSent(fn (HttpRequest $request): bool => str_contains($request->body(), '628111111111'));
        Http::assertSent(fn (HttpRequest $request): bool => str_contains($request->body(), '628222222222'));
    }

    public function test_payroll_automatically_deducts_only_explicit_absent_days(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->travelTo(today()->startOfMonth()->addDay()->setTime(12, 0));
        $employee = User::factory()->create(['is_admin' => false]);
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
        foreach (['present', 'late', 'leave', 'absent'] as $day => $status) {
            DB::table('attendances')->insert([
                'user_id' => $employee->id,
                'attendance_date' => $monthStart->copy()->addDays($day)->toDateString(),
                'status' => $status,
                'late_minutes' => $status === 'late' ? 20 : 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $expectedAbsenceDeduction = round(3000000 / $monthStart->daysInMonth, 2);

        $this->actingAs($admin)
            ->post(route('admin.payroll.process'), ['month' => $month])
            ->assertRedirect(route('admin.payroll.index', ['month' => $month]));

        $payroll = DB::table('payrolls')->where('user_id', $employee->id)->first();
        $this->assertSame(2, (int) $payroll->attendance_days);
        $this->assertSame(1, (int) $payroll->late_count);
        $this->assertSame(1, (int) $payroll->absence_days);
        $this->assertSame($expectedAbsenceDeduction, (float) $payroll->absence_deduction);
        $this->assertSame($expectedAbsenceDeduction, (float) $payroll->deductions);
        $this->assertSame(3000000 - $expectedAbsenceDeduction, (float) $payroll->net_pay);
        $this->get(route('admin.payroll.index', ['month' => $month, 'payroll' => $payroll->id]))
            ->assertOk()
            ->assertSee('Potongan absensi (1 hari alpha)')
            ->assertSee('Tarif harian ('.$monthStart->daysInMonth.' hari kalender)')
            ->assertSee(number_format(round(3000000 / $monthStart->daysInMonth, 2), 2, ',', '.'));

        $this->post(route('admin.payroll.items.store', $payroll->id), [
            'month' => $month,
            'type' => 'deduction',
            'label' => 'Potongan manual',
            'amount' => 50000,
        ])->assertRedirect(route('admin.payroll.index', ['month' => $month, 'payroll' => $payroll->id]));

        $payroll = DB::table('payrolls')->where('id', $payroll->id)->first();
        $this->assertSame($expectedAbsenceDeduction + 50000, (float) $payroll->deductions);
        $this->assertSame(3000000 - $expectedAbsenceDeduction - 50000, (float) $payroll->net_pay);
    }
}
