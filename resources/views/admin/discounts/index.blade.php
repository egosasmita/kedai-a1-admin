@extends('layouts.admin')

@section('page-title', 'Kelola Diskon')
@section('page-subtitle', 'Atur harga promosi dan masa berlaku diskon menu')
@section('active', 'diskon')

@section('content')
    @if (session('status'))
        <div class="menu-flash" role="status">{{ session('status') }}</div>
    @endif
    <x-admin.validation-errors />

    <section class="menu-toolbar">
        <form class="menu-filters" action="{{ route('admin.discounts.index') }}" method="GET">
            <label class="menu-search">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 5 5"/></svg>
                <input type="search" name="search" value="{{ request('search') }}" placeholder="Cari menu..." aria-label="Cari menu">
            </label>
            <select name="status" aria-label="Filter status diskon">
                <option value="">Semua menu</option>
                <option value="active" @selected(request('status') === 'active')>Diskon aktif</option>
                <option value="expired" @selected(request('status') === 'expired')>Diskon berakhir</option>
                <option value="none" @selected(request('status') === 'none')>Tanpa diskon</option>
            </select>
            <button class="filter-submit" type="submit">Terapkan</button>
        </form>
        <a class="button button-primary menu-add-button" href="{{ route('admin.menus.index') }}">Kelola menu</a>
    </section>

    <section class="dashboard-card discount-bulk-card">
        <div class="menu-list-heading">
            <div>
                <h2>Diskon beberapa menu</h2>
                <p>Pilih menu pada tabel untuk menerapkan persentase yang sama atau menghapus diskon secara massal.</p>
            </div>
            <span data-selected-discount-count>0 menu dipilih</span>
        </div>
        <form id="bulk-discount-form" class="discount-bulk-form" action="{{ route('admin.discounts.bulk') }}" method="POST">
            @csrf
            <label class="discount-field">
                <span>Diskon (%)</span>
                <input type="number" name="discount_percent" value="{{ old('discount_percent') }}" min="0.01" max="99.99" step="0.01" placeholder="Contoh: 15" required>
            </label>
            <label class="discount-field">
                <span>Berakhir pada</span>
                <input type="datetime-local" name="discount_end_time" value="{{ old('discount_end_time') }}" required>
            </label>
            <button class="button button-primary" type="submit" name="action" value="apply">Terapkan diskon</button>
            <button class="discount-clear-button bulk-clear-button" type="submit" name="action" value="remove" formnovalidate onclick="return confirm('Hapus diskon dari semua menu yang dipilih?')">Hapus diskon dipilih</button>
        </form>
    </section>

    <section class="dashboard-card menu-list-card">
        <div class="menu-list-heading">
            <div>
                <h2>Diskon menu</h2>
                <p>{{ $discountCount }} menu memiliki pengaturan diskon</p>
            </div>
            @if (request()->hasAny(['search', 'status']))
                <a class="menu-clear-filter" href="{{ route('admin.discounts.index') }}">Hapus filter</a>
            @endif
        </div>

        @if ($menus->isEmpty())
            <div class="menu-empty-state">
                <h3>Menu tidak ditemukan</h3>
                <p>Ubah filter atau tambahkan menu terlebih dahulu.</p>
            </div>
        @else
            <div class="menu-table-scroll">
                <table class="menu-table discount-table">
                    <thead>
                        <tr>
                            <th scope="col"><input type="checkbox" data-select-all-discounts aria-label="Pilih semua menu pada halaman ini"></th>
                            <th scope="col">MENU</th>
                            <th scope="col">HARGA NORMAL</th>
                            <th scope="col">STATUS DISKON</th>
                            <th scope="col">ATUR DISKON</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($menus as $menu)
                            @php
                                $hasDiscount = $menu->discount_price !== null;
                                $discountActive = $hasDiscount && ($menu->discount_end_time === null || $menu->discount_end_time->isFuture());
                            @endphp
                            <tr>
                                <td><input type="checkbox" class="discount-menu-checkbox" name="menu_ids[]" value="{{ $menu->id }}" form="bulk-discount-form" aria-label="Pilih {{ $menu->name }} untuk diskon massal"></td>
                                <td>
                                    <span class="menu-item-copy">
                                        <strong>{{ $menu->name }}</strong>
                                        <small>{{ $menu->slug }}</small>
                                    </span>
                                </td>
                                <td>Rp {{ number_format((float) $menu->price, 0, ',', '.') }}</td>
                                <td>
                                    @if (! $hasDiscount)
                                        <span class="ops-badge is-inactive">Tanpa diskon</span>
                                    @elseif ($discountActive)
                                        <span class="ops-badge">Rp {{ number_format((float) $menu->discount_price, 0, ',', '.') }}</span>
                                        <small class="discount-expiry">s.d. {{ $menu->discount_end_time?->format('d/m/Y H:i') ?? 'tanpa batas' }}</small>
                                    @else
                                        <span class="ops-badge is-empty">Berakhir</span>
                                        <small class="discount-expiry">{{ $menu->discount_end_time?->format('d/m/Y H:i') }}</small>
                                    @endif
                                </td>
                                <td>
                                    <div class="discount-actions">
                                        <form class="discount-row-form" action="{{ route('admin.discounts.update', $menu) }}" method="POST">
                                            @csrf
                                            @method('PATCH')
                                            <label class="discount-field">
                                                <span>Harga diskon</span>
                                                <input type="text" name="discount_price" value="{{ $menu->discount_price }}" inputmode="decimal" data-money-input data-money-decimals="2" placeholder="Rp" aria-label="Harga diskon {{ $menu->name }}">
                                            </label>
                                            <label class="discount-field discount-end-field">
                                                <span>Berakhir</span>
                                                <input type="datetime-local" name="discount_end_time" value="{{ $menu->discount_end_time?->format('Y-m-d\TH:i') }}" aria-label="Waktu berakhir diskon {{ $menu->name }}">
                                            </label>
                                            <button class="button button-primary discount-save-button" type="submit">Simpan</button>
                                        </form>
                                        @if ($hasDiscount)
                                            <form action="{{ route('admin.discounts.destroy', $menu) }}" method="POST" onsubmit="return confirm('Hapus diskon {{ addslashes($menu->name) }}?')">
                                                @csrf
                                                @method('DELETE')
                                                <button class="discount-clear-button" type="submit">Hapus</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="menu-pagination">
                <span>Menampilkan {{ $menus->firstItem() }}–{{ $menus->lastItem() }} dari {{ $menus->total() }} menu</span>
                {{ $menus->onEachSide(1)->links('pagination::simple-tailwind') }}
            </div>
        @endif
    </section>

    <script>
        (() => {
            const checkboxes = [...document.querySelectorAll(".discount-menu-checkbox")];
            const selectAll = document.querySelector("[data-select-all-discounts]");
            const selectedCount = document.querySelector("[data-selected-discount-count]");

            if (!selectAll || !selectedCount) return;

            const updateSelectedCount = () => {
                const count = checkboxes.filter((checkbox) => checkbox.checked).length;
                selectedCount.textContent = `${count} menu dipilih`;
                selectAll.checked = checkboxes.length > 0 && count === checkboxes.length;
                selectAll.indeterminate = count > 0 && count < checkboxes.length;
            };

            checkboxes.forEach((checkbox) => checkbox.addEventListener("change", updateSelectedCount));
            selectAll.addEventListener("change", () => {
                checkboxes.forEach((checkbox) => {
                    checkbox.checked = selectAll.checked;
                });
                updateSelectedCount();
            });
        })();
    </script>
@endsection
