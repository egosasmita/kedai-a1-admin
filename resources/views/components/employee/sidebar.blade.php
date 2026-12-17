@props(['active' => 'home'])

@php
    $profile = \Illuminate\Support\Facades\DB::table('employee_profiles')
        ->leftJoin('shifts', 'shifts.id', '=', 'employee_profiles.shift_id')
        ->where('employee_profiles.user_id', auth()->id())
        ->first([
            'employee_profiles.position',
            'employee_profiles.employee_number',
            'shifts.name as shift_name',
            'shifts.starts_at as shift_starts_at',
            'shifts.ends_at as shift_ends_at',
        ]);
    $items = [
        ['key' => 'home', 'label' => 'Beranda', 'icon' => '⌂', 'route' => 'employee.dashboard'],
        ['key' => 'check-in', 'label' => 'Absen Masuk', 'icon' => '↪', 'route' => 'employee.attendance.check-in'],
        ['key' => 'check-out', 'label' => 'Absen Pulang', 'icon' => '⇥', 'route' => 'employee.attendance.check-out'],
        ['key' => 'history', 'label' => 'Riwayat', 'icon' => '◷', 'route' => 'employee.attendance.history'],
        ['key' => 'payroll', 'label' => 'Penggajian', 'icon' => 'Rp', 'route' => 'employee.payroll.history'],
        ['key' => 'reports', 'label' => 'Laporan', 'icon' => '▤', 'route' => 'employee.reports.index'],
    ];
@endphp

<aside class="employee-sidebar">
    <div class="employee-top-row">
        <a class="employee-brand" href="{{ route('employee.dashboard') }}">
            <img class="employee-brand-mark" src="{{ asset('logokedaia1.png') }}" alt="">
            <span><strong>Kedai A1</strong><small>PORTAL KARYAWAN</small></span>
        </a>
        <section class="employee-shift-card">
            <span>{{ $profile?->shift_name ?? 'JADWAL SHIFT' }}</span>
            <strong>{{ $profile?->shift_starts_at ? \Illuminate\Support\Carbon::parse($profile->shift_starts_at)->format('H:i').' — '.\Illuminate\Support\Carbon::parse($profile->shift_ends_at)->format('H:i') : 'Belum dijadwalkan' }}</strong>
            <small>Kedai A1 · {{ config('app.locale') === 'id' ? 'Kediri' : 'Kediri' }}</small>
        </section>
        <div class="employee-profile-row">
            <span class="employee-sidebar-avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
            <span><strong>{{ auth()->user()->name }}</strong><small>{{ $profile?->position ?? 'Karyawan' }}{{ $profile?->employee_number ? ' • '.$profile->employee_number : '' }}</small></span>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" aria-label="Keluar dari akun karyawan" title="Keluar">⇥</button>
            </form>
        </div>
    </div>
    <div class="employee-navigation-row">
        <span class="employee-nav-label">RUANG KERJA SAYA</span>
        <nav class="employee-nav" aria-label="Navigasi karyawan">
            @foreach ($items as $item)
                <a class="employee-nav-link {{ $active === $item['key'] ? 'is-active' : '' }}" href="{{ route($item['route']) }}" @if ($active === $item['key']) aria-current="page" @endif>
                    <span aria-hidden="true">{{ $item['icon'] }}</span>{{ $item['label'] }}
                </a>
            @endforeach
        </nav>
    </div>
</aside>
