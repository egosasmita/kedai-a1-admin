@extends(auth()->user()->is_admin ? 'layouts.admin' : 'layouts.employee')

@section('page-title', 'Laporan')
@section('page-subtitle', 'Pilih jenis laporan yang ingin ditinjau atau diekspor')
@section('breadcrumb', 'Laporan')
@section('active', auth()->user()->is_admin ? 'laporan' : 'reports')

@section('content')
    @php
        $isAdmin = auth()->user()->is_admin;
        $indexRoute = $isAdmin ? 'admin.reports.index' : 'employee.reports.index';
        $downloadRoute = $isAdmin ? 'admin.reports.download' : 'employee.reports.download';
        $reportDescriptions = [
            'stock' => 'Pergerakan bahan baku dan kondisi stok terkini.',
            'attendance' => $isAdmin ? 'Rekap kehadiran seluruh karyawan.' : 'Rekap kehadiran pribadimu.',
            'payroll' => $isAdmin ? 'Ringkasan dan rincian penggajian karyawan.' : 'Riwayat penggajian pribadimu.',
        ];
        $reportIcons = ['stock' => '▤', 'attendance' => '◷', 'payroll' => 'Rp'];
        $selectedPeriod = old('period', $selectedPeriod ?? 'monthly');
        $periodInputs = $periodInputs ?? [];
    @endphp

    @unless ($isAdmin)
        <section class="capture-page-heading history-page-heading">
            <span class="employee-eyebrow">LAPORAN PRIBADI · {{ mb_strtoupper(auth()->user()->name) }}</span>
            <h1>Laporan</h1>
            <p>Pilih jenis laporan untuk melihat pratinjau dan mengunduh data milikmu.</p>
        </section>
    @endunless

    @if ($selectedReport === null)
        <section class="report-choice-grid" aria-label="Pilih jenis laporan">
            @foreach ($reportTypes as $value => $label)
                <a class="report-choice-card" href="{{ route($indexRoute, ['report' => $value]) }}">
                    <span class="report-choice-icon" aria-hidden="true">{{ $reportIcons[$value] }}</span>
                    <strong>{{ $label }}</strong>
                    <span>{{ $reportDescriptions[$value] }}</span>
                    <span class="report-choice-action">Pilih laporan <span aria-hidden="true">→</span></span>
                </a>
            @endforeach
        </section>
    @else
        <a class="report-back-link" href="{{ route($indexRoute) }}">← Pilih jenis laporan lain</a>

        <section class="report-panel">
            <div class="card-heading report-heading">
                <div>
                    <h2>Laporan {{ $reportTypes[$selectedReport] }}</h2>
                    <p>Pilih periode untuk memperbarui pratinjau, lalu ekspor bila diperlukan.</p>
                </div>
            </div>

            <form class="report-download-form" action="{{ route($indexRoute) }}" method="GET">
                <input type="hidden" name="report" value="{{ $selectedReport }}">
                <label class="report-field">
                    <span>Periode</span>
                    <select name="period" data-report-period-select required>
                        <option value="weekly" @selected($selectedPeriod === 'weekly')>Mingguan · rentang tanggal</option>
                        <option value="monthly" @selected($selectedPeriod === 'monthly')>Bulanan · bulan dan tahun</option>
                        <option value="yearly" @selected($selectedPeriod === 'yearly')>Tahunan · tahun</option>
                    </select>
                </label>

                <div class="report-period-fields" data-report-period="weekly" @if ($selectedPeriod !== 'weekly') hidden @endif>
                    <label class="report-field">
                        <span>Tanggal mulai</span>
                        <input type="date" name="start_date" value="{{ old('start_date', $periodInputs['start_date'] ?? today()->startOfWeek(\Carbon\Carbon::MONDAY)->toDateString()) }}" @disabled($selectedPeriod !== 'weekly') @required($selectedPeriod === 'weekly')>
                    </label>
                    <label class="report-field">
                        <span>Tanggal akhir</span>
                        <input type="date" name="end_date" value="{{ old('end_date', $periodInputs['end_date'] ?? today()->endOfWeek(\Carbon\Carbon::SUNDAY)->toDateString()) }}" @disabled($selectedPeriod !== 'weekly') @required($selectedPeriod === 'weekly')>
                    </label>
                </div>

                <div class="report-period-fields" data-report-period="monthly" @if ($selectedPeriod !== 'monthly') hidden @endif>
                    <label class="report-field">
                        <span>Bulan</span>
                        <input type="month" name="month" value="{{ old('month', $periodInputs['month'] ?? now()->format('Y-m')) }}" @disabled($selectedPeriod !== 'monthly') @required($selectedPeriod === 'monthly')>
                    </label>
                </div>

                <div class="report-period-fields" data-report-period="yearly" @if ($selectedPeriod !== 'yearly') hidden @endif>
                    <label class="report-field">
                        <span>Tahun</span>
                        <input type="number" name="year" min="2000" max="{{ now()->year }}" step="1" value="{{ old('year', $periodInputs['year'] ?? now()->year) }}" @disabled($selectedPeriod !== 'yearly') @required($selectedPeriod === 'yearly')>
                    </label>
                </div>

                <div class="report-download-actions">
                    <button class="button button-primary" type="submit">Tampilkan preview</button>
                    <button class="button button-primary" type="submit" formaction="{{ route($downloadRoute) }}" name="format" value="csv">Ekspor CSV</button>
                    <button class="button button-primary" type="submit" formaction="{{ route($downloadRoute) }}" name="format" value="xlsx">Ekspor Excel</button>
                </div>
            </form>

            <p class="report-help">
                @if ($selectedReport === 'stock')
                    Preview menampilkan hingga 10 baris. Ekspor mencakup seluruh pergerakan stok pada periode dan kondisi stok terkini.
                @elseif ($selectedReport === 'attendance')
                    Preview menampilkan hingga 10 baris rekap kehadiran untuk periode yang dipilih.
                @else
                    Preview menampilkan ringkasan periode dan hingga 10 rincian penggajian.
                @endif
            </p>
        </section>

        <section class="report-preview-panel" aria-label="Preview laporan">
            <div class="report-preview-heading">
                <div>
                    <h2>Preview laporan {{ strtolower($reportTypes[$selectedReport]) }}</h2>
                    <p>{{ \Illuminate\Support\Carbon::parse($periodRange[0])->locale('id')->translatedFormat('j M Y') }} — {{ \Illuminate\Support\Carbon::parse($periodRange[1])->locale('id')->translatedFormat('j M Y') }}</p>
                </div>
                <span>{{ count($previewRows) }} baris ditampilkan</span>
            </div>

            @if ($summaryHeaders && $summaryRow)
                <div class="report-preview-summary">
                    @foreach ($summaryHeaders as $index => $heading)
                        <div><span>{{ $heading }}</span><strong>{{ $summaryRow[$index] ?? '—' }}</strong></div>
                    @endforeach
                </div>
            @endif

            @if ($previewRows === [])
                <p class="report-preview-empty">Belum ada data untuk ditampilkan pada periode ini.</p>
            @else
                <div class="report-preview-scroll">
                    <table class="report-preview-table">
                        <thead><tr>@foreach ($previewHeaders as $heading)<th>{{ $heading }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach ($previewRows as $row)
                                <tr>@foreach ($row as $value)<td>{{ is_scalar($value) ? $value : '—' }}</td>@endforeach</tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif

    @if ($selectedReport !== null)
        <script>
            (() => {
                const periodSelect = document.querySelector('[data-report-period-select]');
                const groups = document.querySelectorAll('[data-report-period]');
                const updatePeriodFields = () => {
                    groups.forEach((group) => {
                        const active = group.dataset.reportPeriod === periodSelect.value;
                        group.hidden = !active;
                        group.querySelectorAll('input').forEach((input) => {
                            input.disabled = !active;
                            input.required = active;
                        });
                    });
                };

                periodSelect.addEventListener('change', updatePeriodFields);
                updatePeriodFields();
            })();
        </script>
    @endif
@endsection
