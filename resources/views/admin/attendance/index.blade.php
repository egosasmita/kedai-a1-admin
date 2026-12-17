@extends('layouts.admin')

@section('page-title', 'Absensi')
@section('page-subtitle', 'Check in, check out, dan rekap kehadiran tim Kedai A1')
@section('active', 'absensi')

@section('content')
    @if (session('status'))
        <div class="menu-flash" role="status">{{ session('status') }}</div>
    @endif
    <x-admin.validation-errors />
    <section class="attendance-top">
        <article class="attendance-clock">
            <div><span class="ops-kicker">{{ now()->locale('id')->translatedFormat('l, j F Y') }}</span><strong>{{ now()->format('H:i') }}</strong><small>{{ $currentShift ? $currentShift->name.' · jendela absensi aktif' : 'Tidak ada jendela absensi shift saat ini' }}</small></div>
            @if ($date->isToday())
                <div class="attendance-actions">
                    <form method="POST" action="{{ route('admin.attendance.check-in') }}">
                        @csrf
                        <label class="sr-only" for="check-in-user">Pilih karyawan untuk check in</label>
                        <select id="check-in-user" name="user_id" required><option value="">Pilih karyawan</option>@foreach ($checkInEmployees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }} · {{ $employee->assigned_shift_name }}</option>@endforeach</select>
                        <button class="attendance-action-button is-gold" type="submit">◎<span>Check In</span></button>
                    </form>
                    <form method="POST" action="{{ route('admin.attendance.check-out') }}">
                        @csrf
                        <label class="sr-only" for="check-out-user">Pilih karyawan untuk check out</label>
                        <select id="check-out-user" name="user_id" required><option value="">Pilih karyawan</option>@foreach ($checkOutEmployees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }} · {{ $employee->shift_name }}</option>@endforeach</select>
                        <button class="attendance-action-button" type="submit">⇥<span>Check Out</span></button>
                    </form>
                </div>
            @else
                <span class="ops-readonly-note">Absensi hanya dapat dicatat untuk hari ini.</span>
            @endif
        </article>
        <article class="dashboard-card attendance-recap">
            <div class="card-heading"><div><h2>Rekap hari ini</h2><p>{{ $currentShift ? $currentShift->name.' · '.$currentShift->starts_at.'–'.$currentShift->ends_at : 'Semua shift' }}</p></div></div>
            <div class="attendance-recap-grid">
                <div><strong>{{ $presentCount }}</strong><small>Hadir</small></div>
                <div><strong>{{ $lateCount }}</strong><small>Terlambat</small></div>
                <div><strong>{{ $leaveCount }}</strong><small>Cuti</small></div>
                <div><strong>{{ $notRecordedCount }}</strong><small>Belum hadir</small></div>
            </div>
        </article>
    </section>

    <section class="ops-toolbar attendance-toolbar">
        <form class="menu-filters" action="{{ route('admin.attendance.index') }}" method="GET">
            <label class="menu-form-field attendance-filter-date"><span class="sr-only">Tanggal absensi</span><input type="date" name="date" value="{{ $date->toDateString() }}" max="{{ today()->toDateString() }}"></label>
            <select name="shift" aria-label="Filter shift"><option value="">Semua shift</option>@foreach ($shifts as $shift)<option value="{{ $shift->id }}" @selected((string) request('shift') === (string) $shift->id)>{{ $shift->name }}</option>@endforeach</select>
            <button class="filter-submit" type="submit">Terapkan</button>
        </form>
    </section>

    <section class="dashboard-card ops-table-card">
            <div class="menu-list-heading"><div><h2>Rekap harian</h2><p>{{ $employees->count() }} karyawan untuk {{ $date->locale('id')->translatedFormat('j F Y') }}</p></div></div>
            @if ($employees->isEmpty())
                <div class="menu-empty-state"><h3>Belum ada karyawan aktif</h3><p>Tambahkan karyawan untuk mulai mengelola absensi.</p></div>
            @else
                <div class="menu-table-scroll">
                    <table class="menu-table ops-table attendance-table">
                        <thead><tr><th>KARYAWAN</th><th>MASUK</th><th>KELUAR</th><th>DURASI</th><th>STATUS</th><th>BUKTI ABSENSI</th></tr></thead>
                        <tbody>
                        @foreach ($employees as $employee)
                            @php
                                $status = $employee->status ?: 'unrecorded';
                                $duration = $employee->check_in_at && $employee->check_out_at
                                    ? \Illuminate\Support\Carbon::parse($employee->check_in_at)->diffInMinutes(\Illuminate\Support\Carbon::parse($employee->check_out_at))
                                    : null;
                            @endphp
                            <tr>
                                <td><div class="ops-person"><span class="employee-avatar">{{ collect(explode(' ', $employee->name))->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('') }}</span><span class="employee-info"><strong>{{ $employee->name }}</strong><small>{{ $employee->position ?: 'Karyawan' }}{{ $employee->shift_name ? ' · '.$employee->shift_name : '' }}</small></span></div></td>
                                <td>{{ $employee->check_in_at ? \Illuminate\Support\Carbon::parse($employee->check_in_at)->format('H:i') : '—' }}</td>
                                <td>{{ $employee->check_out_at ? \Illuminate\Support\Carbon::parse($employee->check_out_at)->format('H:i') : '—' }}</td>
                                <td>{{ $duration !== null ? floor($duration / 60).'j '.($duration % 60).'m' : '—' }}</td>
                                <td><span class="ops-badge is-{{ $status }}">{{ ['present' => 'Hadir', 'late' => 'Terlambat', 'leave' => 'Cuti', 'absent' => 'Tidak hadir', 'unrecorded' => 'Belum hadir'][$status] ?? $status }}</span>@if ($employee->late_minutes > 0)<small class="ops-block">{{ $employee->late_minutes }} menit</small>@endif</td>
                                <td>
                                    @if ($employee->attendance_id && ($employee->check_in_photo_path || $employee->check_out_photo_path || $employee->check_in_latitude !== null || $employee->check_out_latitude !== null))
                                        <button class="button button-light attendance-proof-open" type="button" data-dialog-open="attendance-proof-dialog-{{ $employee->attendance_id }}">Lihat bukti</button>
                                    @else
                                        <span class="attendance-proof-missing">Belum tersedia</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @foreach ($employees as $employee)
                    @if ($employee->attendance_id && ($employee->check_in_photo_path || $employee->check_out_photo_path || $employee->check_in_latitude !== null || $employee->check_out_latitude !== null))
                        <dialog class="ops-dialog attendance-proof-dialog" id="attendance-proof-dialog-{{ $employee->attendance_id }}" aria-labelledby="attendance-proof-title-{{ $employee->attendance_id }}">
                            <section class="dashboard-card attendance-proof-dialog-card">
                                <div class="menu-editor-heading">
                                    <div>
                                        <h2 id="attendance-proof-title-{{ $employee->attendance_id }}">Bukti absensi · {{ $employee->name }}</h2>
                                        <p>{{ \Illuminate\Support\Carbon::parse($date)->locale('id')->translatedFormat('j F Y') }}</p>
                                    </div>
                                    <button class="editor-close" type="button" data-dialog-close aria-label="Tutup bukti absensi">×</button>
                                </div>
                                <div class="attendance-proof-dialog-content">
                                    @foreach ([
                                        'Masuk' => [
                                            'type' => 'check-in',
                                            'photo' => $employee->check_in_photo_path,
                                            'latitude' => $employee->check_in_latitude,
                                            'longitude' => $employee->check_in_longitude,
                                            'accuracy' => $employee->check_in_location_accuracy,
                                        ],
                                        'Pulang' => [
                                            'type' => 'check-out',
                                            'photo' => $employee->check_out_photo_path,
                                            'latitude' => $employee->check_out_latitude,
                                            'longitude' => $employee->check_out_longitude,
                                            'accuracy' => $employee->check_out_location_accuracy,
                                        ],
                                    ] as $label => $proof)
                                        <article class="attendance-proof-section">
                                            <h3>Absen {{ strtolower($label) }}</h3>
                                            <div class="attendance-proof-photo-wrap">
                                                @if ($proof['photo'])
                                                    <img class="attendance-proof-photo" src="{{ route('admin.attendance.proof', ['attendance' => $employee->attendance_id, 'type' => $proof['type']]) }}" alt="Foto absen {{ strtolower($label) }} {{ $employee->name }}" loading="lazy">
                                                @else
                                                    <p class="attendance-proof-empty">Foto tidak tersedia</p>
                                                @endif
                                            </div>
                                            <div class="attendance-proof-location">
                                                @if ($proof['latitude'] !== null && $proof['longitude'] !== null)
                                                    <p><strong>Koordinat</strong><br>{{ number_format((float) $proof['latitude'], 6, '.', '') }}, {{ number_format((float) $proof['longitude'], 6, '.', '') }}</p>
                                                    @if ($proof['accuracy'] !== null)
                                                        <p>Akurasi perangkat ±{{ number_format((float) $proof['accuracy'], 0, ',', '.') }} m</p>
                                                    @endif
                                                    <a class="button button-light" href="https://www.google.com/maps/search/?api=1&amp;query={{ $proof['latitude'] }},{{ $proof['longitude'] }}" target="_blank" rel="noopener noreferrer">Buka di Google Maps</a>
                                                @else
                                                    <p class="attendance-proof-empty">Lokasi tidak tersedia</p>
                                                @endif
                                            </div>
                                        </article>
                                    @endforeach
                                </div>
                            </section>
                        </dialog>
                    @endif
                @endforeach
            @endif
    </section>
    <section class="dashboard-card ops-month-card ops-full-width-card">
            <div class="card-heading attendance-month-heading">
                <div><h2>Rekap bulanan</h2><p>{{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $month)->locale('id')->translatedFormat('F Y') }} · seluruh tim</p></div>
                <form class="attendance-export-form" method="GET" action="{{ route('admin.attendance.index') }}">
                    <input type="hidden" name="date" value="{{ $date->toDateString() }}">
                    @if (request('shift'))<input type="hidden" name="shift" value="{{ request('shift') }}">@endif
                    <label class="sr-only" for="attendance-report-month">Bulan rekap absensi</label>
                    <input id="attendance-report-month" type="month" name="month" value="{{ $month }}">
                    <button class="filter-submit" type="submit">Tampilkan</button>
                    <button class="button button-primary" type="submit" formaction="{{ route('admin.attendance.export') }}">Export CSV</button>
                </form>
            </div>
            @php
                $denominator = max(1, (int) $monthSummary->recorded);
                $monthlyRate = $monthSummary->recorded > 0
                    ? round(((int) $monthSummary->present + (int) $monthSummary->late) / $denominator * 100, 1)
                    : 0;
            @endphp
            <div class="monthly-attendance-summary"><strong>{{ number_format($monthlyRate, 1, ',', '.') }}%</strong><span>{{ number_format((int) $monthSummary->recorded, 0, ',', '.') }} catatan absensi</span></div>
            <div class="attendance-month-stats">
                <div><span>Hadir</span><strong>{{ (int) $monthSummary->present }}</strong></div>
                <div><span>Terlambat</span><strong>{{ (int) $monthSummary->late }}</strong></div>
                <div><span>Cuti</span><strong>{{ (int) $monthSummary->leave_count }}</strong></div>
                <div><span>Tidak hadir</span><strong>{{ (int) $monthSummary->absent }}</strong></div>
            </div>
            <p class="ops-help">Persentase menunjukkan kehadiran (hadir dan terlambat) dibandingkan seluruh catatan absensi pada bulan ini.</p>
    </section>
@endsection
