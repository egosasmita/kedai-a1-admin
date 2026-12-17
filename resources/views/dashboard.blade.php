@extends('layouts.admin')

@section('page-title', 'Dashboard')
@section('page-subtitle', 'Selamat '.$greeting.', '.explode(' ', trim(auth()->user()->name))[0].'. Berikut kondisi operasional kedai hari ini.')
@section('active', 'dashboard')

@section('content')
    <div class="ops-dashboard">
        <section class="stats-grid ops-dashboard-stats" aria-label="Ringkasan operasional">
            <x-admin.stat-card
                label="Menu tersedia"
                :value="number_format((int) $availableMenuCount, 0, ',', '.')"
                :detail="'dari '.number_format((int) $menuCount, 0, ',', '.').' menu terdaftar'"
                icon="grid"
            />
            <x-admin.stat-card
                label="Karyawan aktif"
                :value="number_format((int) $employeeCount, 0, ',', '.')"
                detail="Karyawan masih bekerja"
                icon="users"
            />
            <x-admin.stat-card
                label="Kehadiran hari ini"
                :value="$employeeCount > 0 ? $todayAttendance.' / '.$employeeCount : '—'"
                :detail="$employeeCount > 0 ? $todayAttendanceRate.'% dari karyawan aktif' : 'Belum ada karyawan aktif'"
                icon="calendar"
            />
            <x-admin.stat-card
                class="ops-stock-stat"
                label="Stok menipis"
                :value="number_format((int) $lowStockCount, 0, ',', '.')"
                detail="Bahan di bawah minimum"
                icon="warning"
            />
        </section>

        <section class="ops-attention" aria-labelledby="ops-attention-title">
            <div class="ops-attention-heading">
                <h2 id="ops-attention-title">Perlu perhatian</h2>
                <span class="ops-priority-badge">
                    {{ $lowStockCount > 0 ? $lowStockCount.' prioritas' : 'Semua terkendali' }}
                </span>
            </div>
            <div class="ops-attention-items">
                <article class="ops-attention-item">
                    <span class="ops-attention-icon is-warning" aria-hidden="true">!</span>
                    <div>
                        <strong>
                            @if ($lowStockCount > 0)
                                {{ $lowStockCount }} bahan baku di bawah stok minimum
                            @else
                                Stok bahan baku aman
                            @endif
                        </strong>
                        <p>
                            @if ($lowStockCount > 0)
                                Periksa jumlah dan catat penambahan stok.
                            @else
                                Tidak ada bahan aktif di bawah batas minimum.
                            @endif
                        </p>
                    </div>
                </article>
                <article class="ops-attention-item">
                    <span class="ops-attention-icon" aria-hidden="true">Rp</span>
                    <div>
                        <strong>Penggajian {{ $payrollMonthLabel }}</strong>
                        <p>
                            @if ((int) $payrollSummary->employee_count === 0)
                                Periode ini belum diproses.
                            @elseif ($payrollSummary->pending_count > 0)
                                {{ number_format((int) $payrollSummary->pending_count, 0, ',', '.') }} dari {{ number_format((int) $payrollSummary->employee_count, 0, ',', '.') }} pembayaran belum tercatat.
                            @else
                                Semua pembayaran periode ini sudah tercatat.
                            @endif
                        </p>
                    </div>
                </article>
            </div>
        </section>

        <section class="ops-dashboard-main-grid">
            <article class="dashboard-card ops-attendance-card" aria-labelledby="attendance-chart-title">
                <div class="ops-card-heading">
                    <div>
                        <h2 id="attendance-chart-title">Kehadiran 7 hari terakhir</h2>
                        <p>{{ $weekStart->locale('id')->translatedFormat('j F') }}–{{ $today->locale('id')->translatedFormat('j F Y') }} · Jumlah karyawan hadir</p>
                    </div>
                    <span class="ops-soft-badge">Hari ini: {{ $todayAttendance }} hadir</span>
                </div>

                <div class="ops-attendance-chart" role="img" aria-label="Jumlah karyawan hadir selama tujuh hari terakhir">
                    @foreach ($attendanceDays as $day)
                        <div class="ops-attendance-day">
                            <span class="ops-attendance-count">{{ $day['present'] }}</span>
                            <div class="ops-attendance-track">
                                <span
                                    class="ops-attendance-bar {{ $day['date']->isToday() ? 'is-today' : '' }}"
                                    style="height: {{ $day['rate'] }}%"
                                ></span>
                            </div>
                            <span class="ops-attendance-label">{{ $day['label'] }}</span>
                        </div>
                    @endforeach
                </div>
                @if ($employeeCount === 0)
                    <p class="ops-chart-note">Belum ada karyawan aktif untuk ditampilkan.</p>
                @endif
            </article>

            <article class="dashboard-card ops-activity-card" aria-labelledby="recent-activity-title">
                <div class="ops-card-heading">
                    <div>
                        <h2 id="recent-activity-title">Aktivitas terbaru</h2>
                        <p>Catatan absensi dan pergerakan stok</p>
                    </div>
                    <span class="ops-soft-badge">Terkini</span>
                </div>
                <div class="ops-activity-list">
                    @forelse ($recentActivities as $activity)
                        <div class="ops-activity-row">
                            <time datetime="{{ $activity['time']->toIso8601String() }}">
                                {{ $activity['time']->isToday() ? $activity['time']->format('H.i') : $activity['time']->format('d.m') }}
                            </time>
                            <span class="ops-activity-dot {{ $activity['status_class'] }}" aria-hidden="true"></span>
                            <div>
                                <strong>{{ $activity['status'] }} · {{ $activity['actor'] }}</strong>
                                <small>{{ $activity['detail'] }}</small>
                            </div>
                        </div>
                    @empty
                        <p class="ops-dashboard-empty">Belum ada aktivitas absensi atau stok.</p>
                    @endforelse
                </div>
            </article>
        </section>

        <section class="ops-dashboard-summary-grid">
            <article class="dashboard-card ops-inventory-card" aria-labelledby="inventory-summary-title">
                <div class="ops-card-heading">
                    <div>
                        <h2 id="inventory-summary-title">Ringkasan persediaan</h2>
                        <p>Kondisi bahan baku saat ini</p>
                    </div>
                </div>
                <div class="ops-inventory-total">
                    <strong>{{ number_format((int) $stockSummary->item_count, 0, ',', '.') }}</strong>
                    <span>bahan baku aktif</span>
                </div>
                @php
                    $safeStockPercent = $stockSummary->item_count > 0
                        ? round(($stockSummary->safe_stock_count / $stockSummary->item_count) * 100, 2)
                        : 0;
                    $lowStockPercent = $stockSummary->item_count > 0
                        ? round(($stockSummary->low_stock_count / $stockSummary->item_count) * 100, 2)
                        : 0;
                @endphp
                <div class="ops-stock-meter {{ (int) $stockSummary->item_count === 0 ? 'is-empty' : '' }}" role="img" aria-label="{{ $stockSummary->safe_stock_count }} stok aman dan {{ $stockSummary->low_stock_count }} stok menipis">
                    <span class="is-safe" style="width: {{ $safeStockPercent }}%"></span>
                    <span class="is-low" style="width: {{ $lowStockPercent }}%"></span>
                </div>
                <div class="ops-stock-legend">
                    <span><i class="is-safe"></i>{{ number_format((int) $stockSummary->safe_stock_count, 0, ',', '.') }} stok aman</span>
                    <span><i class="is-low"></i>{{ number_format((int) $stockSummary->low_stock_count, 0, ',', '.') }} stok menipis</span>
                </div>
                <div class="ops-inventory-value">
                    <span>Nilai persediaan</span>
                    <strong>Rp {{ number_format((float) $stockSummary->stock_value, 0, ',', '.') }}</strong>
                    <small>Berdasarkan biaya satuan</small>
                </div>
            </article>

            <article class="dashboard-card ops-payroll-card" aria-labelledby="payroll-summary-title">
                <div class="ops-card-heading">
                    <div>
                        <h2 id="payroll-summary-title">Ringkasan penggajian</h2>
                        <p>Total gaji bersih · {{ number_format((int) $payrollSummary->employee_count, 0, ',', '.') }} karyawan</p>
                    </div>
                    <span class="ops-payroll-period">{{ $payrollMonthLabel }}</span>
                </div>
                <strong class="ops-payroll-total">Rp {{ number_format((float) $payrollSummary->net_total, 0, ',', '.') }}</strong>
                <div class="ops-payroll-breakdown">
                    <div><span>Gaji pokok</span><strong>Rp {{ number_format((float) $payrollSummary->base_total, 0, ',', '.') }}</strong></div>
                    <div><span>Tambahan & lembur</span><strong>+ Rp {{ number_format((float) $payrollSummary->additions_total, 0, ',', '.') }}</strong></div>
                    <div><span>Potongan</span><strong>− Rp {{ number_format((float) $payrollSummary->deductions_total, 0, ',', '.') }}</strong></div>
                </div>
            </article>
        </section>

        <footer class="ops-dashboard-footer">
            <span>Ringkasan operasional berdasarkan data terbaru.</span>
            <span>Kedai A1 / Operasional</span>
        </footer>
    </div>
@endsection
