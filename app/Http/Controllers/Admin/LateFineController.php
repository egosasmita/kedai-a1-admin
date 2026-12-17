<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class LateFineController extends Controller
{
    public function index(): View
    {
        return view('admin.late-fines.index', [
            'setting' => Setting::query()->first(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'late_fine_per_hour' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
        ]);

        DB::transaction(function () use ($validated): void {
            $setting = Setting::query()->lockForUpdate()->first();
            if ($setting === null) {
                Setting::query()->create([
                    'shop_name' => config('app.name', 'Kedai A1'),
                    'late_fine_per_hour' => $validated['late_fine_per_hour'],
                ]);

                return;
            }

            $setting->late_fine_per_hour = $validated['late_fine_per_hour'];
            $setting->save();
        });

        return redirect()->route('admin.late-fines.index')
            ->with('status', 'Pengaturan denda keterlambatan berhasil disimpan.');
    }
}
