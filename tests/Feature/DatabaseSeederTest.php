<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_populates_all_modules_without_duplicates(): void
    {
        config([
            'admin.name' => 'Admin Kedai',
            'admin.email' => 'admin@kedaia1.test',
            'admin.password' => 'test-admin-password',
            'admin.employee.name' => 'Ego',
            'admin.employee.email' => 'egosasmita123@gmail.com',
            'admin.employee.password' => 'test-employee-password',
        ]);

        DB::table('shifts')->insert([
            [
                'name' => 'Shift Pagi',
                'starts_at' => '07:00:00',
                'ends_at' => '15:00:00',
                'is_active' => true,
                'sort_order' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Shift Siang',
                'starts_at' => '11:00:00',
                'ends_at' => '19:00:00',
                'is_active' => true,
                'sort_order' => 2,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Shift Sore',
                'starts_at' => '15:00:00',
                'ends_at' => '23:00:00',
                'is_active' => true,
                'sort_order' => 3,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->seed();
        DB::table('attendances')->insert([
            'user_id' => DB::table('users')->where('email', 'egosasmita123@gmail.com')->value('id'),
            'shift_id' => DB::table('shifts')->where('name', 'Shift Pagi')->value('id'),
            'attendance_date' => today()->toDateString(),
            'check_in_at' => now(),
            'status' => 'present',
            'late_minutes' => 0,
            'notes' => 'Data dummy absensi.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('employee_profiles')
            ->where('user_id', DB::table('users')->where('email', 'egosasmita123@gmail.com')->value('id'))
            ->update(['hired_at' => '2025-01-01', 'base_salary' => 123]);
        $this->seed();

        $this->assertDatabaseCount('users', 5);
        $this->assertDatabaseCount('categories', 4);
        $this->assertDatabaseCount('menus', 10);
        $this->assertDatabaseCount('settings', 1);
        $this->assertDatabaseHas('settings', [
            'shop_name' => 'Kedai A1',
            'late_fine_per_hour' => 0,
        ]);
        $this->assertDatabaseHas('menus', [
            'slug' => 'americano',
            'cost_price' => 4440,
        ]);
        $this->assertDatabaseCount('employee_profiles', 4);
        $this->assertDatabaseCount('shifts', 3);
        $this->assertSame(2, DB::table('shifts')->where('is_active', true)->count());
        $this->assertDatabaseHas('shifts', [
            'name' => 'Shift Pagi',
            'starts_at' => '07:00:00',
            'ends_at' => '17:00:00',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('shifts', ['name' => 'Shift Siang', 'is_active' => false]);
        $shiftAssignments = DB::table('employee_profiles')
            ->select('shift_id')
            ->selectRaw('COUNT(*) as employee_count')
            ->groupBy('shift_id')
            ->orderBy('shift_id')
            ->pluck('employee_count')
            ->map(fn ($count) => (int) $count)
            ->all();
        $this->assertSame([2, 2], $shiftAssignments);
        $this->assertDatabaseHas('shifts', [
            'name' => 'Shift Sore',
            'starts_at' => '17:00:00',
            'ends_at' => '01:00:00',
            'is_active' => true,
        ]);
        $this->assertDatabaseCount('stock_items', 16);
        $this->assertDatabaseCount('stock_transactions', 16);
        $this->assertDatabaseCount('menu_ingredients', 23);
        $this->assertDatabaseCount('attendances', 0);
        $this->assertDatabaseCount('payroll_periods', 1);
        $this->assertDatabaseCount('payrolls', 1);
        $this->assertDatabaseCount('payroll_items', 3);
        $this->assertDatabaseCount('payroll_payments', 0);
        $this->assertDatabaseHas('payrolls', [
            'attendance_days' => 0,
            'late_count' => 0,
            'absence_days' => 0,
            'absence_deduction' => 0,
            'late_deduction' => 0,
        ]);
        $this->assertDatabaseHas('payroll_items', [
            'label' => 'Potongan manual',
            'amount' => 50000,
        ]);

        $this->assertDatabaseHas('employee_profiles', [
            'employee_number' => 'A1-DUMMY-001',
            'position' => 'Barista',
            'employment_status' => 'active',
            'whatsapp_phone' => '628978313762',
        ]);
        $this->assertDatabaseHas('users', [
            'name' => 'Ego',
            'email' => 'egosasmita123@gmail.com',
            'is_admin' => false,
        ]);
        $this->assertDatabaseHas('employee_profiles', [
            'user_id' => DB::table('users')->where('email', 'egosasmita123@gmail.com')->value('id'),
            'hired_at' => '2026-02-18',
            'base_salary' => 500000,
        ]);
        $this->assertDatabaseHas('users', [
            'name' => 'Bima',
            'email' => 'bima12345@gmail.com',
            'is_admin' => false,
        ]);
        $this->assertDatabaseHas('employee_profiles', [
            'user_id' => DB::table('users')->where('email', 'bima12345@gmail.com')->value('id'),
            'whatsapp_phone' => '6285856977185',
            'hired_at' => '2026-03-01',
            'base_salary' => 700000,
        ]);
        $this->assertDatabaseHas('users', [
            'name' => 'Imad',
            'email' => 'westerimad123@gmail.com',
            'is_admin' => false,
        ]);
        $this->assertDatabaseHas('employee_profiles', [
            'user_id' => DB::table('users')->where('email', 'westerimad123@gmail.com')->value('id'),
            'whatsapp_phone' => '6285749417639',
            'hired_at' => '2026-08-19',
            'base_salary' => 600000,
        ]);
        $this->assertDatabaseHas('users', [
            'name' => 'Angger',
            'email' => 'angger123@gmail.com',
            'is_admin' => false,
        ]);
        $anggerId = DB::table('users')->where('email', 'angger123@gmail.com')->value('id');
        $this->assertDatabaseHas('employee_profiles', [
            'user_id' => $anggerId,
            'whatsapp_phone' => '6281553920778',
            'hired_at' => '2026-03-01',
            'base_salary' => 800000,
        ]);
        $this->assertNotNull(DB::table('employee_profiles')->where('user_id', $anggerId)->value('shift_id'));
        $this->assertDatabaseHas('stock_items', [
            'sku' => 'DUMMY-SUGAR-001',
            'quantity' => 0.5,
            'minimum_quantity' => 1,
        ]);
        $this->assertDatabaseHas('menu_ingredients', [
            'quantity_per_serving' => 0.018,
            'notes' => 'Takaran contoh per porsi.',
        ]);
    }
}
