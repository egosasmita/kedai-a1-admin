@extends('layouts.admin')

@section('page-title', 'Rekap Stok')
@section('page-subtitle', 'Ringkasan persediaan saat ini dan pergerakan stok per periode')
@section('active', 'stok')

@section('content')
    <section class="ops-toolbar">
        <form class="stock-report-filters" action="{{ route('admin.stock.report') }}" method="GET">
            <label class="report-field">
                <span>Dari tanggal</span>
                <input type="date" name="start_date" value="{{ $filters['start_date'] }}" required>
            </label>
            <label class="report-field">
                <span>Sampai tanggal</span>
                <input type="date" name="end_date" value="{{ $filters['end_date'] }}" required>
            </label>
            <label class="report-field">
                <span>Bahan baku</span>
                <select name="stock_item_id">
                    <option value="">Semua bahan</option>
                    @foreach ($stockOptions as $option)
                        <option value="{{ $option->id }}" @selected((string) ($filters['stock_item_id'] ?? '') === (string) $option->id)>{{ $option->name }}</option>
                    @endforeach
                </select>
            </label>
            <button class="button button-primary stock-report-submit" type="submit">Terapkan</button>
        </form>
        <div class="ops-toolbar-actions">
            <a class="button button-primary" href="{{ route('admin.reports.index') }}">Unduh laporan lengkap</a>
            <a class="menu-clear-filter" href="{{ route('admin.stock.index') }}">Kembali ke stok</a>
        </div>
    </section>

    <section class="stock-report-summary" aria-label="Ringkasan persediaan">
        <article class="dashboard-card stock-report-stat">
            <span>Bahan aktif</span>
            <strong>{{ number_format((int) $inventorySummary->item_count, 0, ',', '.') }}</strong>
        </article>
        <article class="dashboard-card stock-report-stat">
            <span>Nilai persediaan</span>
            <strong>Rp {{ number_format((float) $inventorySummary->inventory_value, 0, ',', '.') }}</strong>
        </article>
        <article class="dashboard-card stock-report-stat">
            <span>Menipis</span>
            <strong>{{ number_format((int) $inventorySummary->low_count, 0, ',', '.') }}</strong>
        </article>
        <article class="dashboard-card stock-report-stat">
            <span>Habis</span>
            <strong>{{ number_format((int) $inventorySummary->empty_count, 0, ',', '.') }}</strong>
        </article>
        <article class="dashboard-card stock-report-stat">
            <span>Transaksi masuk · periode</span>
            <strong>{{ number_format((int) $movementSummary->in_count, 0, ',', '.') }}</strong>
            <small>{{ number_format((int) $movementSummary->transaction_count, 0, ',', '.') }} transaksi total</small>
        </article>
        <article class="dashboard-card stock-report-stat">
            <span>Transaksi keluar · periode</span>
            <strong>{{ number_format((int) $movementSummary->out_count, 0, ',', '.') }}</strong>
            <small>{{ $filters['start_date'] }} — {{ $filters['end_date'] }}</small>
        </article>
    </section>

    <section class="dashboard-card ops-table-card stock-report-card">
        <div class="menu-list-heading">
            <div><h2>Persediaan saat ini</h2><p>Jumlah dan nilai dihitung dari stok terkini</p></div>
        </div>
        @if ($inventory->isEmpty())
            <div class="menu-empty-state"><h3>Belum ada data persediaan</h3><p>Tambahkan bahan baku atau ubah filter yang dipilih.</p></div>
        @else
            <div class="menu-table-scroll">
                <table class="menu-table ops-table">
                    <thead><tr><th>BAHAN BAKU</th><th>STOK</th><th>BATAS MINIMUM</th><th>BIAYA / SATUAN</th><th>NILAI STOK</th><th>KONDISI</th></tr></thead>
                    <tbody>
                    @foreach ($inventory as $item)
                        @php
                            $condition = (float) $item->quantity <= 0 ? 'empty' : ((float) $item->quantity <= (float) $item->minimum_quantity ? 'low' : 'safe');
                            $conditionLabel = ['safe' => 'Aman', 'low' => 'Menipis', 'empty' => 'Habis'][$condition];
                        @endphp
                        <tr>
                            <td><div class="ops-stock-name"><strong>{{ $item->name }}</strong><small>{{ $item->sku ?: 'Tanpa SKU' }}</small></div></td>
                            <td><strong class="ops-number">{{ number_format((float) $item->quantity, 3, ',', '.') }}</strong> <small>{{ $item->unit }}</small></td>
                            <td>{{ number_format((float) $item->minimum_quantity, 3, ',', '.') }} {{ $item->unit }}</td>
                            <td>Rp {{ number_format((float) $item->unit_cost, 0, ',', '.') }}</td>
                            <td>Rp {{ number_format((float) $item->quantity * (float) $item->unit_cost, 0, ',', '.') }}</td>
                            <td><span class="ops-badge is-{{ $condition }}">{{ $conditionLabel }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="dashboard-card ops-table-card stock-report-card">
        <div class="menu-list-heading">
            <div><h2>Pergerakan stok</h2><p>{{ $transactions->total() }} transaksi pada periode terpilih</p></div>
        </div>
        @if ($transactions->isEmpty())
            <div class="menu-empty-state"><h3>Tidak ada transaksi pada periode ini</h3><p>Coba pilih rentang tanggal atau bahan baku lain.</p></div>
        @else
            <div class="menu-table-scroll">
                <table class="menu-table ops-table">
                    <thead><tr><th>WAKTU</th><th>BAHAN BAKU</th><th>JENIS</th><th>JUMLAH</th><th>STOK SEBELUM</th><th>STOK SESUDAH</th><th>DICATAT OLEH</th><th>REFERENSI</th></tr></thead>
                    <tbody>
                    @foreach ($transactions as $transaction)
                        <tr>
                            <td>{{ \Illuminate\Support\Carbon::parse($transaction->occurred_at)->format('d/m/Y H:i') }}</td>
                            <td>{{ $transaction->item_name }}</td>
                            <td>{{ ['in' => 'Masuk', 'out' => 'Keluar', 'adjustment' => 'Penyesuaian'][$transaction->type] }}</td>
                            <td>{{ number_format((float) $transaction->quantity, 3, ',', '.') }} {{ $transaction->unit }}</td>
                            <td>{{ number_format((float) $transaction->quantity_before, 3, ',', '.') }}</td>
                            <td>{{ number_format((float) $transaction->quantity_after, 3, ',', '.') }}</td>
                            <td>{{ $transaction->recorder_name ?? '—' }}</td>
                            <td>{{ $transaction->reference ?: '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="menu-pagination">
                <span>Menampilkan {{ $transactions->firstItem() }}–{{ $transactions->lastItem() }} dari {{ $transactions->total() }} transaksi</span>
                {{ $transactions->onEachSide(1)->links('pagination::simple-tailwind') }}
            </div>
        @endif
    </section>
@endsection
