<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kuitansi Penggajian {{ $payroll->period_name }} - Kedai A1</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 28px; background: #f5f2e8; color: #27382d; font: 14px/1.5 Arial, sans-serif; }
        .receipt { max-width: 760px; margin: 0 auto; padding: 34px; border: 1px solid #ded8c8; background: #fffefa; }
        .actions { display: flex; justify-content: space-between; gap: 12px; max-width: 760px; margin: 0 auto 14px; }
        .actions a, .actions button { padding: 9px 14px; border: 1px solid #315a3e; border-radius: 6px; background: #315a3e; color: #fff; font: inherit; text-decoration: none; cursor: pointer; }
        .actions a { background: transparent; color: #315a3e; }
        .receipt-header { display: flex; justify-content: space-between; gap: 24px; padding-bottom: 20px; border-bottom: 2px solid #315a3e; }
        .receipt-brand { display: flex; align-items: center; gap: 12px; }
        .receipt-brand img { width: 78px; height: 78px; object-fit: contain; }
        h1, h2, p { margin: 0; }
        h1 { margin-bottom: 4px; font-size: 24px; }
        .muted, .receipt-number { color: #687568; }
        .receipt-number { text-align: right; }
        .receipt-title { margin: 24px 0 16px; text-align: center; }
        .receipt-title h2 { font-size: 20px; letter-spacing: .06em; }
        .receipt-title p { margin-top: 4px; color: #687568; }
        .details { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px 24px; margin-bottom: 22px; }
        .details div { display: flex; justify-content: space-between; gap: 12px; border-bottom: 1px solid #eee9dc; padding: 6px 0; }
        .details span { color: #687568; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 9px 4px; border-bottom: 1px solid #e8e2d4; text-align: left; }
        th:last-child, td:last-child { text-align: right; white-space: nowrap; }
        .total td { border-top: 2px solid #315a3e; border-bottom: 0; font-size: 17px; font-weight: 700; }
        .payment-note { margin-top: 16px; color: #687568; }
        .signatures { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-top: 50px; text-align: center; }
        .signature { min-height: 76px; display: flex; flex-direction: column; justify-content: space-between; }
        .signature span { padding-top: 42px; }
        @media (max-width: 600px) {
            body { padding: 12px; }
            .receipt { padding: 20px 16px; }
            .receipt-header { flex-direction: column; gap: 10px; }
            .receipt-number { text-align: left; }
            .details { grid-template-columns: 1fr; gap: 4px; }
        }
        @media print {
            @page { size: A4; margin: 16mm; }
            body { padding: 0; background: #fff; }
            .receipt { max-width: none; padding: 0; border: 0; }
            .actions { display: none; }
            .receipt-brand img { print-color-adjust: exact; }
        }
    </style>
</head>
<body>
    <nav class="actions" aria-label="Aksi kuitansi">
        <a href="{{ $backUrl }}">Kembali</a>
        <button type="button" onclick="window.print()">Cetak kuitansi</button>
    </nav>
    <main class="receipt">
        <header class="receipt-header">
            <div class="receipt-brand">
                <img src="{{ asset('logokedaia1.png') }}" alt="">
                <div>
                    <h1>Kedai A1</h1>
                    <p class="muted">Bukti pembayaran penggajian</p>
                </div>
            </div>
            <p class="receipt-number">
                No. kuitansi<br>
                <strong>KWT-{{ \Illuminate\Support\Carbon::parse($payroll->starts_on)->format('Y') }}-{{ str_pad((string) $payroll->id, 6, '0', STR_PAD_LEFT) }}</strong>
            </p>
        </header>

        <section class="receipt-title">
            <h2>KUITANSI PEMBAYARAN GAJI</h2>
            <p>Periode {{ $payroll->period_name }}</p>
        </section>

        <section class="details" aria-label="Informasi karyawan dan pembayaran">
            <div><span>Nama karyawan</span><strong>{{ $payroll->employee_name }}</strong></div>
            <div><span>Jabatan</span><strong>{{ $payroll->position ?: 'Karyawan' }}</strong></div>
            @if ($payroll->employee_number)
                <div><span>No. karyawan</span><strong>{{ $payroll->employee_number }}</strong></div>
            @endif
            <div><span>Periode kerja</span><strong>{{ \Illuminate\Support\Carbon::parse($payroll->starts_on)->format('d/m/Y') }} – {{ \Illuminate\Support\Carbon::parse($payroll->ends_on)->format('d/m/Y') }}</strong></div>
            <div><span>Tanggal pembayaran</span><strong>{{ $payroll->paid_at ? \Illuminate\Support\Carbon::parse($payroll->paid_at)->locale('id')->translatedFormat('d F Y, H:i') : '—' }}</strong></div>
            <div><span>Metode pembayaran</span><strong>{{ $payment ? ($methodLabels[$payment->method] ?? 'Lainnya') : 'Tercatat' }}</strong></div>
            @if ($payment?->reference)
                <div><span>Referensi pembayaran</span><strong>{{ $payment->reference }}</strong></div>
            @endif
            <div><span>Hari hadir</span><strong>{{ $payroll->attendance_days }} hari</strong></div>
        </section>

        <table>
            <thead><tr><th>Rincian</th><th>Jumlah</th></tr></thead>
            <tbody>
                <tr><td>Gaji pokok prorata</td><td>Rp {{ number_format((float) $payroll->base_salary, 0, ',', '.') }}</td></tr>
                <tr><td>Upah lembur</td><td>Rp {{ number_format((float) $payroll->overtime_amount, 0, ',', '.') }}</td></tr>
                <tr><td>Tunjangan</td><td>Rp {{ number_format((float) $payroll->allowances, 0, ',', '.') }}</td></tr>
                <tr><td>Bonus</td><td>Rp {{ number_format((float) $payroll->bonus, 0, ',', '.') }}</td></tr>
                @if ((float) $payroll->absence_deduction > 0)
                    <tr><td>Potongan ketidakhadiran ({{ $payroll->absence_days }} hari)</td><td>− Rp {{ number_format((float) $payroll->absence_deduction, 0, ',', '.') }}</td></tr>
                @endif
                @if ((float) $payroll->late_deduction > 0)
                    <tr><td>Denda keterlambatan</td><td>− Rp {{ number_format((float) $payroll->late_deduction, 0, ',', '.') }}</td></tr>
                @endif
                @if ((float) $payroll->deductions > (float) $payroll->absence_deduction + (float) $payroll->late_deduction)
                    <tr><td>Potongan lainnya</td><td>− Rp {{ number_format((float) $payroll->deductions - (float) $payroll->absence_deduction - (float) $payroll->late_deduction, 0, ',', '.') }}</td></tr>
                @endif
                <tr class="total"><td>Gaji bersih dibayarkan</td><td>Rp {{ number_format((float) $payroll->net_pay, 0, ',', '.') }}</td></tr>
            </tbody>
        </table>

        <p class="payment-note">Kuitansi ini merupakan bukti pembayaran gaji yang tercatat pada sistem Kedai A1.</p>
        <section class="signatures" aria-label="Tanda tangan">
            <div class="signature"><strong>Pihak Kedai A1</strong><span>( ____________________ )</span></div>
            <div class="signature"><strong>Penerima</strong><span>{{ $payroll->employee_name }}</span></div>
        </section>
    </main>
</body>
</html>
