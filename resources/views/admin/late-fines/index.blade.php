@extends('layouts.admin')

@section('page-title', 'Denda Keterlambatan')
@section('page-subtitle', 'Atur potongan gaji untuk setiap jam keterlambatan karyawan')
@section('active', 'denda')

@section('content')
    @if (session('status'))
        <div class="menu-flash" role="status">{{ session('status') }}</div>
    @endif
    <x-admin.validation-errors />

    <section class="dashboard-card">
        <div class="menu-list-heading">
            <div>
                <h2>Tarif denda per jam</h2>
                <p>Tarif ini digunakan saat penghitungan gaji berdasarkan menit keterlambatan pada catatan absensi.</p>
            </div>
        </div>
        <form class="menu-editor-form" action="{{ route('admin.late-fines.update') }}" method="POST">
            @csrf
            @method('PATCH')
            <label class="menu-form-field" for="late-fine-per-hour">
                <span>Denda keterlambatan per jam (Rp)</span>
                <input
                    id="late-fine-per-hour"
                    name="late_fine_per_hour"
                    type="text"
                    inputmode="numeric"
                    data-money-input
                    value="{{ old('late_fine_per_hour', $setting?->late_fine_per_hour ?? 0) }}"
                    required
                >
            </label>
            <p class="ops-help">Setiap jam keterlambatan yang dimulai dihitung satu jam. Contoh: terlambat 1 jam 1 menit dihitung 2 jam. Isi Rp0 untuk menonaktifkan denda.</p>
            <div class="menu-editor-actions">
                <button class="button button-primary" type="submit">Simpan pengaturan</button>
            </div>
        </form>
    </section>
@endsection
