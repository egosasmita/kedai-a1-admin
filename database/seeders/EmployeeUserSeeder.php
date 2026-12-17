<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class EmployeeUserSeeder extends Seeder
{
    private const ADDITIONAL_EMPLOYEES = [
        [
            'name' => 'Bima',
            'email' => 'bima12345@gmail.com',
            'whatsapp_phone' => '6285856977185',
            'hired_at' => '2026-03-01',
            'base_salary' => 700000,
        ],
        [
            'name' => 'Imad',
            'email' => 'westerimad123@gmail.com',
            'whatsapp_phone' => '6285749417639',
            'hired_at' => '2026-08-19',
            'base_salary' => 600000,
        ],
        [
            'name' => 'Angger',
            'email' => 'angger123@gmail.com',
            'whatsapp_phone' => '6281553920778',
            'hired_at' => '2026-03-01',
            'base_salary' => 800000,
        ],
    ];

    public static function roster(): array
    {
        return [
            [
                'name' => config('admin.employee.name'),
                'email' => config('admin.employee.email'),
                'whatsapp_phone' => '628978313762',
                'hired_at' => '2026-02-18',
                'base_salary' => 500000,
            ],
            ...self::ADDITIONAL_EMPLOYEES,
        ];
    }

    public function run(): void
    {
        $password = config('admin.employee.password') ?: '12345678';

        if (! is_string($password)) {
            throw new RuntimeException('EMPLOYEE_PASSWORD must be a string.');
        }

        $seenEmails = [];
        foreach (self::roster() as $employeeData) {
            $name = $employeeData['name'];
            $emailValue = $employeeData['email'];
            if (! is_string($name) || trim($name) === '') {
                throw new RuntimeException('Set a valid name for every seeded employee.');
            }
            if (! is_string($emailValue) || ! filter_var(trim($emailValue), FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Set a valid email address for every seeded employee.');
            }
            $email = mb_strtolower(trim($emailValue));

            if ($email === mb_strtolower((string) config('admin.email'))) {
                throw new RuntimeException('Employee email addresses must be different from ADMIN_EMAIL.');
            }

            if (isset($seenEmails[$email])) {
                throw new RuntimeException('Seeded employee email addresses must be unique.');
            }
            $seenEmails[$email] = true;

            $employee = User::firstOrNew(['email' => $email]);
            if ($employee->exists && $employee->is_admin) {
                throw new RuntimeException("The configured employee email {$email} already belongs to an admin user.");
            }

            $employee->name = trim($name);
            $employee->password = $password;
            $employee->is_admin = false;
            $employee->save();
        }
    }
}
