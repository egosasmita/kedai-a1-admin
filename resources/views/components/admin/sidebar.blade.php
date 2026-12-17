@props(['active' => 'dashboard'])

<aside class="admin-sidebar">
    <div class="sidebar-top-row">
        <a class="sidebar-brand" href="{{ route('dashboard') }}" aria-label="Kedai A1, dashboard">
            <img class="sidebar-brand-mark" src="{{ asset('logokedaia1.png') }}" alt="">
            <span class="sidebar-brand-copy">
                <span>Kedai A1</span>
                <small>ADMIN KEDAI</small>
            </span>
        </a>

        <section class="shift-card" aria-label="Informasi shift aktif">
            <span class="shift-label">{{ $shift['name'] }}</span>
            <strong>
                @if ($shift['starts_at'] && $shift['ends_at'])
                    {{ $shift['starts_at'] }} <span>—</span> {{ $shift['ends_at'] }}
                @else
                    —
                @endif
            </strong>
            <span class="shift-staff">{{ $shift['employee_count'] }} karyawan bertugas</span>
        </section>

        <button class="sidebar-notification-button" type="button" aria-label="Notifikasi">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                <path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9ZM10 21h4" />
            </svg>
            <span aria-hidden="true"></span>
        </button>

        <div class="sidebar-profile">
            <span class="profile-avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
            <span class="profile-copy">
                <strong>{{ auth()->user()->name }}</strong>
                <small>{{ auth()->user()->is_admin ? 'Pemilik Kedai' : 'Karyawan' }}</small>
            </span>
            <form class="sidebar-logout-form" method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="sidebar-logout-button" type="submit" aria-label="Keluar dari akun admin" title="Keluar">⇥</button>
            </form>
        </div>
    </div>

    <div class="sidebar-navigation-row">
        <nav class="sidebar-navigation" aria-label="Navigasi admin">
            @php
                $navigationItems = [
                    ['key' => 'dashboard', 'label' => 'Dashboard', 'compact' => 'Dasbor', 'href' => route('dashboard')],
                    ['key' => 'menu', 'label' => 'Kelola Menu', 'compact' => 'Menu', 'href' => route('admin.menus.index')],
                    ['key' => 'diskon', 'label' => 'Kelola Diskon', 'compact' => 'Diskon', 'href' => route('admin.discounts.index')],
                    ['key' => 'stok', 'label' => 'Kelola Stok', 'compact' => 'Stok', 'href' => route('admin.stock.index')],
                    ['key' => 'karyawan', 'label' => 'Data Karyawan', 'compact' => 'Kary.', 'href' => route('admin.employees.index')],
                    ['key' => 'absensi', 'label' => 'Absensi', 'compact' => 'Absen', 'href' => route('admin.attendance.index')],
                    ['key' => 'penggajian', 'label' => 'Penggajian', 'compact' => 'Gaji', 'href' => route('admin.payroll.index')],
                    ['key' => 'denda', 'label' => 'Denda Telat', 'compact' => 'Denda', 'href' => route('admin.late-fines.index')],
                    ['key' => 'laporan', 'label' => 'Laporan', 'compact' => 'Laporan', 'href' => route('admin.reports.index')],
                ];
            @endphp

            @foreach ($navigationItems as $item)
                <a
                    class="sidebar-link {{ $active === $item['key'] ? 'is-active' : '' }}"
                    href="{{ $item['href'] }}"
                    aria-label="{{ $item['label'] }}"
                    title="{{ $item['label'] }}"
                    @if ($active === $item['key']) aria-current="page" @endif
                >
                    <span class="sidebar-link-label">{{ $item['label'] }}</span>
                    <span class="sidebar-link-compact">{{ $item['compact'] }}</span>
                </a>
            @endforeach
        </nav>
        <div class="sidebar-section-label">OPERASIONAL KEDAI</div>
    </div>
</aside>
