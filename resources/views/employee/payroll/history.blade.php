@extends('layouts.employee')

@section('page-title', 'Riwayat Penggajian')
@section('breadcrumb', 'Penggajian')
@section('active', 'payroll')

@section('content')
    @php
        $statusLabels = ['draft' => 'Draft', 'review' => 'Ditinjau', 'ready' => 'Siap dibayar', 'paid' => 'Dibayar'];
    @endphp
    <section class="capture-page-heading history-page-heading">
        <span class="employee-eyebrow">DATA GAJI PRIBADI · {{ mb_strtoupper(auth()->user()->name) }}</span>
        <h1>Riwayat Penggajian</h1>
        <p>Lihat perhitungan dan status pembayaran gajimu.</p>
    </section>
    <section class="employee-history-page-card">
        <div class="employee-history-toolbar">
            <div><h2>Riwayat gaji</h2><p>{{ $payrolls->total() }} catatan penggajian</p></div>
        </div>
        @if ($payrolls->isEmpty())
            <div class="employee-history-empty"><span>Rp</span><strong>Belum ada riwayat gaji</strong><p>Data penggajianmu akan tampil setelah admin memproses periode gaji.</p></div>
        @else
            <div class="employee-history-table-scroll">
                <table class="employee-history-table">
                    <thead><tr><th>PERIODE</th><th>GAJI POKOK PRORATA</th><th>TAMBAHAN</th><th>POTONGAN</th><th>GAJI BERSIH</th><th>STATUS</th><th>DIBAYAR PADA</th><th>KUITANSI</th></tr></thead>
                    <tbody>
                    @foreach ($payrolls as $payroll)
                        <tr>
                            <td><strong>{{ $payroll->period_name }}</strong></td>
                            <td>Rp {{ number_format((float) $payroll->base_salary, 0, ',', '.') }}</td>
                            <td>Rp {{ number_format((float) $payroll->overtime_amount + (float) $payroll->allowances + (float) $payroll->bonus, 0, ',', '.') }}</td>
                            <td>Rp {{ number_format((float) $payroll->deductions, 0, ',', '.') }}</td>
                            <td><strong>Rp {{ number_format((float) $payroll->net_pay, 0, ',', '.') }}</strong></td>
                            <td><span class="employee-status-pill is-{{ $payroll->status }}">{{ $statusLabels[$payroll->status] ?? $payroll->status }}</span></td>
                            <td>{{ $payroll->paid_at ? \Illuminate\Support\Carbon::parse($payroll->paid_at)->locale('id')->translatedFormat('d M Y, H:i') : '—' }}</td>
                            <td>
                                @if ($payroll->status === 'paid')
                                    <a class="employee-receipt-link" href="{{ route('employee.payroll.receipt', $payroll->payroll_id) }}">Cetak kuitansi</a>
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="employee-history-pagination"><span>Menampilkan {{ $payrolls->firstItem() }}–{{ $payrolls->lastItem() }} dari {{ $payrolls->total() }} catatan</span>{{ $payrolls->onEachSide(1)->links('pagination::simple-tailwind') }}</div>
        @endif
    </section>
@endsection
