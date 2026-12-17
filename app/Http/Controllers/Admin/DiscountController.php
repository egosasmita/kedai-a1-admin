<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Menu;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DiscountController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'expired', 'none'])],
        ]);

        $menus = Menu::query()
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('slug', 'like', "%{$search}%");
                });
            })
            ->when($filters['status'] ?? null, function (Builder $query, string $status): void {
                match ($status) {
                    'active' => $query->whereNotNull('discount_price')
                        ->where(function (Builder $query): void {
                            $query->whereNull('discount_end_time')->orWhere('discount_end_time', '>', now());
                        }),
                    'expired' => $query->whereNotNull('discount_price')
                        ->whereNotNull('discount_end_time')
                        ->where('discount_end_time', '<=', now()),
                    'none' => $query->whereNull('discount_price'),
                };
            })
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        return view('admin.discounts.index', [
            'menus' => $menus,
            'discountCount' => Menu::query()->whereNotNull('discount_price')->count(),
        ]);
    }

    public function update(Request $request, Menu $menu): RedirectResponse
    {
        $validated = $request->validate([
            'discount_price' => [
                'nullable',
                'numeric',
                'gt:0',
                'required_with:discount_end_time',
                function (string $attribute, mixed $value, Closure $fail) use ($menu): void {
                    if ($value !== null && (float) $value >= (float) $menu->price) {
                        $fail('Harga diskon harus lebih rendah dari harga normal.');
                    }
                },
            ],
            'discount_end_time' => ['nullable', 'date', 'after:now', 'required_with:discount_price'],
        ], [
            'discount_end_time.after' => 'Waktu berakhir diskon harus di masa mendatang.',
        ]);

        $menu->update([
            'discount_price' => $validated['discount_price'] ?? null,
            'discount_end_time' => $validated['discount_end_time'] ?? null,
        ]);

        return redirect()->route('admin.discounts.index')
            ->with('status', 'Diskon menu berhasil diperbarui.');
    }

    public function applyBulk(Request $request): RedirectResponse
    {
        $action = $request->input('action', 'apply');
        $rules = [
            'action' => ['sometimes', Rule::in(['apply', 'remove'])],
            'menu_ids' => ['required', 'array', 'min:1'],
            'menu_ids.*' => ['required', 'integer', 'distinct', 'exists:menus,id'],
        ];

        if ($action === 'apply') {
            $rules['discount_percent'] = ['required', 'numeric', 'gt:0', 'lt:100'];
            $rules['discount_end_time'] = ['required', 'date', 'after:now'];
        }

        $validated = $request->validate($rules, [
            'menu_ids.required' => 'Pilih setidaknya satu menu untuk diberi diskon.',
            'menu_ids.min' => 'Pilih setidaknya satu menu untuk diberi diskon.',
            'discount_percent.lt' => 'Persentase diskon harus kurang dari 100%.',
            'discount_end_time.after' => 'Waktu berakhir diskon harus di masa mendatang.',
        ]);
        $action = $validated['action'] ?? 'apply';
        $affectedCount = 0;

        DB::transaction(function () use ($validated, $action, &$affectedCount): void {
            $menus = Menu::query()
                ->whereIn('id', $validated['menu_ids'])
                ->lockForUpdate()
                ->get();

            if ($menus->count() !== count($validated['menu_ids'])) {
                throw ValidationException::withMessages([
                    'menu_ids' => 'Sebagian menu yang dipilih sudah tidak tersedia. Muat ulang halaman dan coba lagi.',
                ]);
            }

            if ($action === 'remove') {
                foreach ($menus as $menu) {
                    if ($menu->discount_price === null) {
                        continue;
                    }

                    $menu->update([
                        'discount_price' => null,
                        'discount_end_time' => null,
                    ]);
                    $affectedCount++;
                }

                return;
            }

            foreach ($menus as $menu) {
                $discountPrice = round(
                    (float) $menu->price * (100 - (float) $validated['discount_percent']) / 100,
                    2,
                );

                if ($discountPrice <= 0 || $discountPrice >= (float) $menu->price) {
                    throw ValidationException::withMessages([
                        'discount_percent' => "Persentase diskon tidak menghasilkan harga yang valid untuk menu {$menu->name}.",
                    ]);
                }

                $menu->update([
                    'discount_price' => $discountPrice,
                    'discount_end_time' => $validated['discount_end_time'],
                ]);
            }
            $affectedCount = $menus->count();
        });

        if ($action === 'remove') {
            return redirect()->route('admin.discounts.index')
                ->with('status', 'Diskon berhasil dihapus dari '.$affectedCount.' menu.');
        }

        return redirect()->route('admin.discounts.index')
            ->with('status', 'Diskon '.$validated['discount_percent'].'% berhasil diterapkan pada '.$affectedCount.' menu.');
    }

    public function destroy(Menu $menu): RedirectResponse
    {
        $menu->update([
            'discount_price' => null,
            'discount_end_time' => null,
        ]);

        return redirect()->route('admin.discounts.index')
            ->with('status', 'Diskon menu berhasil dihapus.');
    }
}
