<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EmployeeController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'resigned'])],
        ]);

        $employees = DB::table('users')
            ->leftJoin('employee_profiles', 'employee_profiles.user_id', '=', 'users.id')
            ->where('users.is_admin', false)
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('users.name', 'like', "%{$search}%")
                        ->orWhere('users.email', 'like', "%{$search}%")
                        ->orWhere('employee_profiles.employee_number', 'like', "%{$search}%")
                        ->orWhere('employee_profiles.position', 'like', "%{$search}%");
                });
            })
            ->when($filters['status'] ?? null, function (Builder $query, string $status): void {
                if ($status === 'active') {
                    $query->where(function (Builder $query): void {
                        $query->whereNull('employee_profiles.id')
                            ->orWhere('employee_profiles.employment_status', 'active');
                    });
                } else {
                    $query->where('employee_profiles.employment_status', $status);
                }
            })
            ->select([
                'users.id',
                'users.name',
                'users.email',
                'users.created_at as account_created_at',
                'employee_profiles.employee_number',
                'employee_profiles.whatsapp_phone',
                'employee_profiles.position',
                'employee_profiles.hired_at',
                'employee_profiles.base_salary',
                'employee_profiles.employment_status',
                'employee_profiles.shift_id as shift_id',
                'shifts.name as shift_name',
                'shifts.starts_at as shift_starts_at',
                'shifts.ends_at as shift_ends_at',
            ])
            ->leftJoin('shifts', 'shifts.id', '=', 'employee_profiles.shift_id')
            ->orderBy('users.name')
            ->paginate(8)
            ->withQueryString();

        return view('admin.employees.index', [
            'employees' => $employees,
            'shifts' => DB::table('shifts')
                ->where(function (Builder $query): void {
                    $query->where('is_active', true)
                        ->orWhereIn('id', DB::table('employee_profiles')->whereNotNull('shift_id')->select('shift_id'));
                })
                ->orderBy('sort_order')
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
            'employee_number' => ['nullable', 'string', 'max:30', 'unique:employee_profiles,employee_number'],
            'whatsapp_phone' => ['nullable', 'string', 'max:20', 'regex:/^(?:\+?62|0)[0-9\s().-]{7,16}$/'],
            'position' => ['required', 'string', 'max:100'],
            'shift_id' => ['required', 'integer', Rule::exists('shifts', 'id')->where(fn (Builder $query) => $query->where('is_active', true))],
            'hired_at' => ['nullable', 'date', 'before_or_equal:today'],
            'base_salary' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
        ]);

        DB::transaction(function () use ($validated): void {
            $user = User::create([
                'name' => trim($validated['name']),
                'email' => mb_strtolower(trim($validated['email'])),
                'password' => $validated['password'],
                'is_admin' => false,
            ]);

            DB::table('employee_profiles')->insert([
                'user_id' => $user->id,
                'employee_number' => filled($validated['employee_number'] ?? null) ? trim($validated['employee_number']) : null,
                'whatsapp_phone' => filled($validated['whatsapp_phone'] ?? null)
                    ? preg_replace('/\D+/', '', $validated['whatsapp_phone'])
                    : null,
                'position' => trim($validated['position']),
                'shift_id' => $validated['shift_id'],
                'hired_at' => $validated['hired_at'] ?? null,
                'base_salary' => $validated['base_salary'],
                'employment_status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return redirect()->route('admin.employees.index')->with('status', 'Akun dan profil karyawan berhasil dibuat.');
    }

    public function updateShift(Request $request, int $userId): RedirectResponse
    {
        $validated = $request->validate([
            'shift_id' => ['required', 'integer', Rule::exists('shifts', 'id')->where(fn (Builder $query) => $query->where('is_active', true))],
        ]);
        $profile = DB::table('employee_profiles')
            ->join('users', 'users.id', '=', 'employee_profiles.user_id')
            ->where('employee_profiles.user_id', $userId)
            ->where('users.is_admin', false)
            ->first(['employee_profiles.user_id']);

        if ($profile === null) {
            abort(404);
        }

        DB::table('employee_profiles')->where('user_id', $userId)->update([
            'shift_id' => $validated['shift_id'],
            'updated_at' => now(),
        ]);

        return redirect()->route('admin.employees.index')->with('status', 'Shift tetap karyawan berhasil diperbarui.');
    }

    public function update(Request $request, int $userId): RedirectResponse
    {
        $employee = User::query()->whereKey($userId)->where('is_admin', false)->firstOrFail();
        $currentShiftId = DB::table('employee_profiles')->where('user_id', $userId)->value('shift_id');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($employee->id)],
            'password' => ['nullable', 'string', 'min:12', 'confirmed'],
            'employee_number' => ['nullable', 'string', 'max:30', Rule::unique('employee_profiles', 'employee_number')->ignore($userId, 'user_id')],
            'whatsapp_phone' => ['nullable', 'string', 'max:20', 'regex:/^(?:\+?62|0)[0-9\s().-]{7,16}$/'],
            'position' => ['required', 'string', 'max:100'],
            'shift_id' => [
                'required',
                'integer',
                Rule::exists('shifts', 'id')->where(function (Builder $query) use ($currentShiftId): void {
                    $query->where('is_active', true)->orWhere('id', $currentShiftId);
                }),
            ],
            'hired_at' => ['nullable', 'date', 'before_or_equal:today'],
            'base_salary' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'employment_status' => ['required', Rule::in(['active', 'inactive', 'resigned'])],
        ]);

        DB::transaction(function () use ($employee, $validated, $userId): void {
            $userValues = [
                'name' => trim($validated['name']),
                'email' => mb_strtolower(trim($validated['email'])),
            ];
            if (filled($validated['password'] ?? null)) {
                $userValues['password'] = $validated['password'];
            }
            $employee->forceFill($userValues)->save();

            DB::table('employee_profiles')->updateOrInsert(
                ['user_id' => $userId],
                [
                    'employee_number' => filled($validated['employee_number'] ?? null) ? trim($validated['employee_number']) : null,
                    'whatsapp_phone' => filled($validated['whatsapp_phone'] ?? null)
                        ? preg_replace('/\D+/', '', $validated['whatsapp_phone'])
                        : null,
                    'position' => trim($validated['position']),
                    'shift_id' => $validated['shift_id'],
                    'hired_at' => $validated['hired_at'] ?? null,
                    'base_salary' => $validated['base_salary'],
                    'employment_status' => $validated['employment_status'],
                    'updated_at' => now(),
                    'created_at' => DB::table('employee_profiles')->where('user_id', $userId)->value('created_at') ?? now(),
                ],
            );
        });

        return redirect()->route('admin.employees.index')
            ->with('status', 'Data karyawan berhasil diperbarui.');
    }
}
