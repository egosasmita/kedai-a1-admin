<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class OperationalDemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $employeeRoster = EmployeeUserSeeder::roster();
        $this->firstOrCreate(
            'settings',
            ['shop_name' => 'Kedai A1'],
            [
                'tagline' => 'Kopi dan cerita baik setiap hari.',
                'address' => 'Nganjuk, Jawa Timur',
                'phone' => '081234567890',
                'instagram' => '@kedaia1',
                'open_hour' => '08:00',
                'close_hour' => '22:00',
                'late_fine_per_hour' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );

        $employee = User::query()
            ->where('email', config('admin.employee.email'))
            ->where('is_admin', false)
            ->first();

        if ($employee === null) {
            throw new RuntimeException('Run EmployeeUserSeeder before OperationalDemoDataSeeder.');
        }

        $admin = User::query()->where('is_admin', true)->first();

        $this->firstOrCreate(
            'employee_profiles',
            ['user_id' => $employee->id],
            [
                'employee_number' => 'A1-DUMMY-001',
                'whatsapp_phone' => $employeeRoster[0]['whatsapp_phone'],
                'position' => 'Barista',
                'hired_at' => $employeeRoster[0]['hired_at'],
                'base_salary' => $employeeRoster[0]['base_salary'],
                'employment_status' => 'active',
                'notes' => 'Profil contoh untuk data awal.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );

        $employeeIds = [$employee->id];
        foreach (array_slice($employeeRoster, 1) as $index => $employeeData) {
            $additionalEmployee = User::query()
                ->where('email', $employeeData['email'])
                ->where('is_admin', false)
                ->first();

            if ($additionalEmployee === null) {
                throw new RuntimeException('Run EmployeeUserSeeder before OperationalDemoDataSeeder.');
            }

            $employeeIds[] = $additionalEmployee->id;
            $this->firstOrCreate(
                'employee_profiles',
                ['user_id' => $additionalEmployee->id],
                [
                    'employee_number' => sprintf('A1-SEED-%03d', $index + 2),
                    'whatsapp_phone' => $employeeData['whatsapp_phone'],
                    'hired_at' => $employeeData['hired_at'],
                    'position' => 'Karyawan',
                    'base_salary' => $employeeData['base_salary'],
                    'employment_status' => 'active',
                    'notes' => 'Profil contoh untuk data awal.',
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
        }

        foreach ($employeeRoster as $index => $employeeData) {
            DB::table('employee_profiles')
                ->where('user_id', $employeeIds[$index])
                ->update([
                    'whatsapp_phone' => $employeeData['whatsapp_phone'],
                    'hired_at' => $employeeData['hired_at'],
                    'base_salary' => $employeeData['base_salary'],
                    'updated_at' => now(),
                ]);
        }

        $shifts = [];
        foreach ([
            ['name' => 'Shift Pagi', 'starts_at' => '07:00:00', 'ends_at' => '17:00:00', 'sort_order' => 1],
            ['name' => 'Shift Sore', 'starts_at' => '17:00:00', 'ends_at' => '01:00:00', 'sort_order' => 2],
        ] as $shift) {
            $existingShift = DB::table('shifts')->where('name', $shift['name'])->first();
            if ($existingShift === null) {
                $shifts[$shift['name']] = DB::table('shifts')->insertGetId([
                    ...$shift,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('shifts')->where('id', $existingShift->id)->update([
                    ...$shift,
                    'is_active' => true,
                    'updated_at' => now(),
                ]);
                $shifts[$shift['name']] = (int) $existingShift->id;
            }
        }

        $shiftIds = array_values($shifts);
        DB::table('shifts')
            ->whereNotIn('id', $shiftIds)
            ->where('is_active', true)
            ->update(['is_active' => false, 'updated_at' => now()]);

        $shiftCounts = array_fill_keys($shiftIds, 0);
        foreach (DB::table('employee_profiles')
            ->whereIn('shift_id', $shiftIds)
            ->select('shift_id')
            ->selectRaw('COUNT(*) as employee_count')
            ->groupBy('shift_id')
            ->get() as $shiftCount) {
            $shiftCounts[(int) $shiftCount->shift_id] = (int) $shiftCount->employee_count;
        }

        $profilesNeedingActiveShift = DB::table('employee_profiles')
            ->where(function (Builder $query) use ($shiftIds): void {
                $query->whereNull('shift_id')
                    ->orWhereNotIn('shift_id', $shiftIds);
            })
            ->orderBy('user_id')
            ->get(['user_id']);

        foreach ($profilesNeedingActiveShift as $profile) {
            $targetShiftId = (int) array_search(min($shiftCounts), $shiftCounts, true);
            DB::table('employee_profiles')
                ->where('user_id', $profile->user_id)
                ->update(['shift_id' => $targetShiftId, 'updated_at' => now()]);
            $shiftCounts[$targetShiftId]++;
        }

        foreach ([
            ['sku' => 'DUMMY-BEAN-001', 'name' => 'Biji kopi house blend', 'unit' => 'kg', 'quantity' => 8, 'minimum_quantity' => 2, 'unit_cost' => 180000],
            ['sku' => 'DUMMY-MILK-001', 'name' => 'Susu segar', 'unit' => 'liter', 'quantity' => 12, 'minimum_quantity' => 4, 'unit_cost' => 22000],
            ['sku' => 'DUMMY-TEA-001', 'name' => 'Bubuk matcha', 'unit' => 'kg', 'quantity' => 1.5, 'minimum_quantity' => 0.5, 'unit_cost' => 250000],
            ['sku' => 'DUMMY-CUP-001', 'name' => 'Gelas take away', 'unit' => 'pcs', 'quantity' => 100, 'minimum_quantity' => 25, 'unit_cost' => 1200],
            ['sku' => 'DUMMY-SUGAR-001', 'name' => 'Gula aren', 'unit' => 'kg', 'quantity' => 0.5, 'minimum_quantity' => 1, 'unit_cost' => 35000],
            ['sku' => 'DUMMY-RICE-001', 'name' => 'Beras', 'unit' => 'kg', 'quantity' => 10, 'minimum_quantity' => 3, 'unit_cost' => 16000],
            ['sku' => 'DUMMY-KATSU-001', 'name' => 'Chicken katsu', 'unit' => 'pcs', 'quantity' => 30, 'minimum_quantity' => 8, 'unit_cost' => 7500],
            ['sku' => 'DUMMY-MENTAI-001', 'name' => 'Saus mentai', 'unit' => 'liter', 'quantity' => 2, 'minimum_quantity' => 0.5, 'unit_cost' => 85000],
            ['sku' => 'DUMMY-NOODLE-001', 'name' => 'Mi telur', 'unit' => 'pcs', 'quantity' => 40, 'minimum_quantity' => 10, 'unit_cost' => 2500],
            ['sku' => 'DUMMY-EGG-001', 'name' => 'Telur ayam', 'unit' => 'pcs', 'quantity' => 30, 'minimum_quantity' => 10, 'unit_cost' => 2500],
            ['sku' => 'DUMMY-OIL-001', 'name' => 'Minyak goreng', 'unit' => 'liter', 'quantity' => 5, 'minimum_quantity' => 2, 'unit_cost' => 18000],
            ['sku' => 'DUMMY-BANANA-001', 'name' => 'Pisang', 'unit' => 'kg', 'quantity' => 4, 'minimum_quantity' => 1, 'unit_cost' => 22000],
            ['sku' => 'DUMMY-CHOCOLATE-001', 'name' => 'Cokelat', 'unit' => 'kg', 'quantity' => 2, 'minimum_quantity' => 0.5, 'unit_cost' => 95000],
            ['sku' => 'DUMMY-CIRENG-001', 'name' => 'Cireng frozen', 'unit' => 'pcs', 'quantity' => 50, 'minimum_quantity' => 15, 'unit_cost' => 1000],
            ['sku' => 'DUMMY-FRIES-001', 'name' => 'Kentang frozen', 'unit' => 'kg', 'quantity' => 5, 'minimum_quantity' => 2, 'unit_cost' => 30000],
            ['sku' => 'DUMMY-WATER-001', 'name' => 'Air mineral botol', 'unit' => 'pcs', 'quantity' => 48, 'minimum_quantity' => 12, 'unit_cost' => 2500],
        ] as $item) {
            $stock = $this->firstOrCreate(
                'stock_items',
                ['sku' => $item['sku']],
                [
                    ...$item,
                    'is_active' => true,
                    'notes' => 'Data dummy awal.',
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
            $this->firstOrCreate(
                'stock_transactions',
                [
                    'stock_item_id' => $stock->id,
                    'reference' => 'DATA-DUMMY-STOK-AWAL-'.$item['sku'],
                ],
                [
                    'recorded_by' => $admin?->id,
                    'type' => 'in',
                    'quantity' => $item['quantity'],
                    'unit_cost' => $item['unit_cost'],
                    'quantity_before' => 0,
                    'quantity_after' => $item['quantity'],
                    'notes' => 'Transaksi stok awal contoh.',
                    'occurred_at' => now()->subDays(2),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
        }

        $recipeRows = [];
        foreach ([
            'americano' => ['DUMMY-BEAN-001' => 0.018, 'DUMMY-CUP-001' => 1],
            'matcha-milk' => ['DUMMY-TEA-001' => 0.02, 'DUMMY-MILK-001' => 0.2, 'DUMMY-CUP-001' => 1],
            'hazelnut-latte' => ['DUMMY-BEAN-001' => 0.018, 'DUMMY-MILK-001' => 0.2, 'DUMMY-SUGAR-001' => 0.02],
            'nasi-katsu-mentai' => ['DUMMY-RICE-001' => 0.15, 'DUMMY-KATSU-001' => 1, 'DUMMY-MENTAI-001' => 0.03],
            'mie-goreng-spesial' => ['DUMMY-NOODLE-001' => 1, 'DUMMY-EGG-001' => 1, 'DUMMY-OIL-001' => 0.02],
            'pisang-choco' => ['DUMMY-BANANA-001' => 0.15, 'DUMMY-CHOCOLATE-001' => 0.03],
            'cireng' => ['DUMMY-CIRENG-001' => 5, 'DUMMY-OIL-001' => 0.02],
            'french-fries' => ['DUMMY-FRIES-001' => 0.15, 'DUMMY-OIL-001' => 0.02],
            'matcha' => ['DUMMY-TEA-001' => 0.02, 'DUMMY-CUP-001' => 1],
            'mineral' => ['DUMMY-WATER-001' => 1],
        ] as $menuSlug => $ingredients) {
            $menuId = DB::table('menus')->where('slug', $menuSlug)->value('id');

            if ($menuId === null) {
                throw new RuntimeException("Missing menu {$menuSlug}; run MenuSeeder first.");
            }

            foreach ($ingredients as $sku => $quantity) {
                $stockItemId = DB::table('stock_items')->where('sku', $sku)->value('id');

                if ($stockItemId === null) {
                    throw new RuntimeException("Missing stock item {$sku} while seeding menu ingredients.");
                }

                $recipeRows[] = [
                    'menu_id' => $menuId,
                    'stock_item_id' => $stockItemId,
                    'quantity_per_serving' => $quantity,
                    'notes' => 'Takaran contoh per porsi.',
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        if ($recipeRows !== []) {
            DB::table('menu_ingredients')->insertOrIgnore($recipeRows);
        }

        DB::table('attendances')
            ->where('user_id', $employee->id)
            ->where('notes', 'Data dummy absensi.')
            ->delete();

        $profile = DB::table('employee_profiles')->where('user_id', $employee->id)->first();
        $start = now()->startOfMonth()->subMonthNoOverflow();
        $end = $start->copy()->endOfMonth();
        $period = $this->firstOrCreate(
            'payroll_periods',
            ['starts_on' => $start->toDateString(), 'ends_on' => $end->toDateString()],
            [
                'name' => $start->locale('id')->translatedFormat('F Y'),
                'status' => 'draft',
                'processed_by' => $admin?->id,
                'notes' => 'Periode contoh untuk pengujian awal.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );

        $attendanceDays = DB::table('attendances')
            ->where('user_id', $employee->id)
            ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
            ->whereIn('status', ['present', 'late'])
            ->count();
        $lateCount = DB::table('attendances')
            ->where('user_id', $employee->id)
            ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
            ->where('status', 'late')
            ->count();
        $absenceDays = DB::table('attendances')
            ->where('user_id', $employee->id)
            ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
            ->where('status', 'absent')
            ->count();
        $lateHours = DB::table('attendances')
            ->where('user_id', $employee->id)
            ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
            ->where('status', 'late')
            ->pluck('late_minutes')
            ->sum(fn ($minutes): int => (int) ceil(max(0, (int) $minutes) / 60));
        $dailyRate = (float) $profile->base_salary / $start->daysInMonth;
        $absenceDeduction = min((float) $profile->base_salary, round($dailyRate * $absenceDays, 2));
        $lateDeduction = round($lateHours * (float) (DB::table('settings')->value('late_fine_per_hour') ?? 0), 2);
        $allowance = 150000;
        $bonus = 100000;
        $manualDeduction = 50000;
        $deduction = $absenceDeduction + $lateDeduction + $manualDeduction;
        $payroll = $this->firstOrCreate(
            'payrolls',
            ['payroll_period_id' => $period->id, 'user_id' => $employee->id],
            [
                'attendance_days' => $attendanceDays,
                'late_count' => $lateCount,
                'absence_days' => $absenceDays,
                'absence_deduction' => $absenceDeduction,
                'late_deduction' => $lateDeduction,
                'overtime_hours' => 0,
                'base_salary' => $profile->base_salary,
                'overtime_amount' => 0,
                'allowances' => $allowance,
                'bonus' => $bonus,
                'deductions' => $deduction,
                'net_pay' => (float) $profile->base_salary + $allowance + $bonus - $deduction,
                'status' => 'draft',
                'notes' => 'Data dummy penggajian; belum dibayarkan.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );

        foreach ([
            ['type' => 'allowance', 'label' => 'Tunjangan transport', 'amount' => $allowance],
            ['type' => 'bonus', 'label' => 'Bonus kinerja', 'amount' => $bonus],
            ['type' => 'deduction', 'label' => 'Potongan manual', 'amount' => $manualDeduction],
        ] as $item) {
            $this->firstOrCreate(
                'payroll_items',
                ['payroll_id' => $payroll->id, 'type' => $item['type'], 'label' => $item['label']],
                [...$item, 'notes' => 'Komponen contoh.', 'created_at' => now(), 'updated_at' => now()],
            );
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $values
     */
    private function firstOrCreate(string $table, array $attributes, array $values): object
    {
        $query = DB::table($table);
        $record = $query->where($attributes)->first();

        if ($record !== null) {
            return $record;
        }

        $id = $query->insertGetId([...$attributes, ...$values]);
        $record = $query->where('id', $id)->first();

        if ($record === null) {
            throw new RuntimeException("Unable to retrieve seeded {$table} record.");
        }

        return $record;
    }

}
