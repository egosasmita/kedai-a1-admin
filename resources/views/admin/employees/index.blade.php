@extends('layouts.admin')

@section('page-title', 'Data Karyawan')
@section('page-subtitle', 'Kelola profil, jabatan, dan status kerja tim Kedai A1')
@section('active', 'karyawan')

@section('content')
    @if (session('status'))
        <div class="menu-flash" role="status">{{ session('status') }}</div>
    @endif
    <x-admin.validation-errors />
    <section class="ops-toolbar">
        <form class="menu-filters" action="{{ route('admin.employees.index') }}" method="GET">
            <label class="menu-search"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 5 5"/></svg><input type="search" name="search" value="{{ request('search') }}" placeholder="Cari nama, jabatan, atau email..." aria-label="Cari karyawan"></label>
            <select name="status" aria-label="Filter status"><option value="">Semua status</option><option value="active" @selected(request('status') === 'active')>Aktif</option><option value="inactive" @selected(request('status') === 'inactive')>Nonaktif</option><option value="resigned" @selected(request('status') === 'resigned')>Resign</option></select>
            <button class="filter-submit" type="submit">Cari</button>
        </form>
        <button class="button button-primary" type="button" data-dialog-open="employee-create-dialog">+ Tambah karyawan</button>
    </section>
    <section class="dashboard-card ops-table-card">
            <div class="menu-list-heading"><div><h2>Daftar karyawan</h2><p>{{ $employees->total() }} akun karyawan</p></div></div>
            @if ($employees->isEmpty())
                <div class="menu-empty-state"><span class="menu-empty-icon">♙</span><h3>Belum ada karyawan</h3><p>Buat profil untuk menambahkan anggota tim Kedai A1.</p></div>
            @else
                <div class="menu-table-scroll">
                    <table class="menu-table ops-table employee-table">
                        <thead><tr><th>KARYAWAN</th><th>ID / JABATAN</th><th>SHIFT TETAP</th><th>BERGABUNG</th><th>GAJI POKOK</th><th>STATUS</th><th>AKSI</th></tr></thead>
                        <tbody>
                        @foreach ($employees as $employee)
                            @php
                                $status = $employee->employment_status ?: 'active';
                                $initials = collect(explode(' ', trim($employee->name)))->filter()->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
                                $editing = (string) old('employee_id') === (string) $employee->id;
                            @endphp
                            <tr>
                                <td><div class="ops-person"><span class="employee-avatar">{{ $initials }}</span><span class="employee-info"><strong>{{ $employee->name }}</strong><small>{{ $employee->email }}</small></span></div></td>
                                <td><strong>{{ $employee->employee_number ?: '—' }}</strong><small class="ops-block">{{ $employee->position ?: 'Profil belum dilengkapi' }}</small></td>
                                <td>
                                    <strong>{{ $employee->shift_name ?? 'Belum ditentukan' }}</strong>
                                    <small class="ops-block">{{ $employee->shift_starts_at ? \Illuminate\Support\Carbon::parse($employee->shift_starts_at)->format('H:i').'–'.\Illuminate\Support\Carbon::parse($employee->shift_ends_at)->format('H:i') : 'Hubungi admin' }}</small>
                                    @if ($shifts->where('is_active', true)->isNotEmpty())
                                        <form action="{{ route('admin.employees.shift.update', $employee->id) }}" method="POST" class="employee-shift-form">
                                            @csrf
                                            @method('PATCH')
                                            <select name="shift_id" aria-label="Ubah shift {{ $employee->name }}">
                                                @foreach ($shifts->where('is_active', true) as $shift)
                                                    <option value="{{ $shift->id }}" @selected((string) $employee->shift_id === (string) $shift->id)>{{ $shift->name }}</option>
                                                @endforeach
                                            </select>
                                            <button class="button button-light" type="submit">Ubah</button>
                                        </form>
                                    @endif
                                </td>
                                <td>{{ $employee->hired_at ? \Illuminate\Support\Carbon::parse($employee->hired_at)->locale('id')->translatedFormat('d M Y') : '—' }}</td>
                                <td>{{ $employee->base_salary !== null ? 'Rp '.number_format((float) $employee->base_salary, 0, ',', '.') : '—' }}</td>
                                <td><span class="ops-badge is-{{ $status }}">{{ ['active' => 'Aktif', 'inactive' => 'Nonaktif', 'resigned' => 'Resign'][$status] ?? $status }}</span></td>
                                <td><button class="button button-light" type="button" data-dialog-open="employee-edit-dialog-{{ $employee->id }}">Edit</button></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="menu-pagination"><span>Menampilkan {{ $employees->firstItem() }}–{{ $employees->lastItem() }} dari {{ $employees->total() }}</span>{{ $employees->onEachSide(1)->links('pagination::simple-tailwind') }}</div>
            @endif
    </section>

    @foreach ($employees as $employee)
        @php
            $editing = (string) old('employee_id') === (string) $employee->id;
            $oldValue = fn (string $key, mixed $value): mixed => $editing ? old($key, $value) : $value;
            $currentStatus = $employee->employment_status ?: 'active';
        @endphp
        <dialog class="ops-dialog" id="employee-edit-dialog-{{ $employee->id }}" aria-labelledby="employee-edit-title-{{ $employee->id }}" @if ($editing && $errors->any()) data-open-on-load @endif>
            <section class="dashboard-card ops-editor-card">
                <div class="menu-editor-heading">
                    <div><h2 id="employee-edit-title-{{ $employee->id }}">Edit data karyawan</h2><p>Perbarui profil, status kerja, dan informasi gaji</p></div>
                    <button class="editor-close" type="button" data-dialog-close aria-label="Tutup form">×</button>
                </div>
                <form class="menu-editor-form" action="{{ route('admin.employees.update', $employee->id) }}" method="POST">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="employee_id" value="{{ $employee->id }}">
                    <label class="menu-form-field"><span>Nama lengkap</span><input name="name" value="{{ $oldValue('name', $employee->name) }}" autocomplete="name" required>@error('name')@if($editing)<small class="field-error">{{ $message }}</small>@endif @enderror</label>
                    <label class="menu-form-field"><span>Email login</span><input type="email" name="email" value="{{ $oldValue('email', $employee->email) }}" autocomplete="email" required>@error('email')@if($editing)<small class="field-error">{{ $message }}</small>@endif @enderror</label>
                    <label class="menu-form-field"><span>Nomor WhatsApp</span><input type="tel" name="whatsapp_phone" value="{{ $oldValue('whatsapp_phone', $employee->whatsapp_phone ?? '') }}" placeholder="08xxxxxxxxxx" autocomplete="tel"><small class="menu-field-hint">Gunakan nomor Indonesia, contoh 081234567890. Diperlukan untuk notifikasi pembayaran gaji.</small>@error('whatsapp_phone')@if($editing)<small class="field-error">{{ $message }}</small>@endif @enderror</label>
                    <div class="menu-form-row">
                        <label class="menu-form-field"><span>Jabatan</span><input name="position" value="{{ $oldValue('position', $employee->position ?? '') }}" maxlength="100" required>@error('position')@if($editing)<small class="field-error">{{ $message }}</small>@endif @enderror</label>
                        <label class="menu-form-field"><span>ID karyawan</span><input name="employee_number" value="{{ $oldValue('employee_number', $employee->employee_number ?? '') }}" maxlength="30">@error('employee_number')@if($editing)<small class="field-error">{{ $message }}</small>@endif @enderror</label>
                    </div>
                    <label class="menu-form-field"><span>Shift tetap</span>
                        <select name="shift_id" required>
                            <option value="">Pilih shift</option>
                            @foreach ($shifts as $shift)
                                <option value="{{ $shift->id }}" @selected((string) $oldValue('shift_id', $employee->shift_id ?? '') === (string) $shift->id) @disabled(!$shift->is_active && (string) $employee->shift_id !== (string) $shift->id)>{{ $shift->name }} · {{ \Illuminate\Support\Carbon::parse($shift->starts_at)->format('H:i') }}–{{ \Illuminate\Support\Carbon::parse($shift->ends_at)->format('H:i') }}{{ !$shift->is_active ? ' (Nonaktif)' : '' }}</option>
                            @endforeach
                        </select>
                        @error('shift_id')@if($editing)<small class="field-error">{{ $message }}</small>@endif @enderror
                    </label>
                    <div class="menu-form-row">
                        <label class="menu-form-field"><span>Tanggal bergabung</span><input type="date" name="hired_at" value="{{ $oldValue('hired_at', $employee->hired_at ?? '') }}" max="{{ today()->toDateString() }}">@error('hired_at')@if($editing)<small class="field-error">{{ $message }}</small>@endif @enderror</label>
                        <label class="menu-form-field"><span>Gaji pokok (Rp)</span><input type="text" name="base_salary" value="{{ $oldValue('base_salary', $employee->base_salary ?? 0) }}" inputmode="numeric" data-money-input required>@error('base_salary')@if($editing)<small class="field-error">{{ $message }}</small>@endif @enderror</label>
                    </div>
                    <label class="menu-form-field"><span>Status kerja</span>
                        <select name="employment_status" required>
                            @foreach (['active' => 'Aktif', 'inactive' => 'Nonaktif', 'resigned' => 'Resign'] as $value => $label)
                                <option value="{{ $value }}" @selected($oldValue('employment_status', $currentStatus) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('employment_status')@if($editing)<small class="field-error">{{ $message }}</small>@endif @enderror
                    </label>
                    <label class="menu-form-field"><span>Kata sandi baru (opsional)</span><input type="password" name="password" autocomplete="new-password" minlength="12"><small class="menu-field-hint">Kosongkan jika tidak ingin mengganti kata sandi. Jika diisi, minimal 12 karakter.</small>@error('password')@if($editing)<small class="field-error">{{ $message }}</small>@endif @enderror</label>
                    <label class="menu-form-field"><span>Ulangi kata sandi baru</span><input type="password" name="password_confirmation" autocomplete="new-password" minlength="12"></label>
                    <button class="button button-primary menu-save-button" type="submit">Simpan perubahan</button>
                </form>
            </section>
        </dialog>
    @endforeach

    <dialog class="ops-dialog" id="employee-create-dialog" aria-labelledby="employee-create-title" @if ($errors->any() && !old('employee_id')) data-open-on-load @endif>
        <section class="dashboard-card ops-editor-card">
            <div class="menu-editor-heading">
                <div><h2 id="employee-create-title">Tambah karyawan</h2><p>Akun login baru dengan akses karyawan</p></div>
                <button class="editor-close" type="button" data-dialog-close aria-label="Tutup form">×</button>
            </div>
            <form class="menu-editor-form" action="{{ route('admin.employees.store') }}" method="POST">
                @csrf
                <label class="menu-form-field"><span>Nama lengkap</span><input name="name" value="{{ old('name') }}" autocomplete="name" required>@error('name')<small class="field-error">{{ $message }}</small>@enderror</label>
                <label class="menu-form-field"><span>Email login</span><input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required>@error('email')<small class="field-error">{{ $message }}</small>@enderror</label>
                <label class="menu-form-field"><span>Nomor WhatsApp</span><input type="tel" name="whatsapp_phone" value="{{ old('whatsapp_phone') }}" placeholder="08xxxxxxxxxx" autocomplete="tel"><small class="menu-field-hint">Gunakan nomor Indonesia, contoh 081234567890. Diperlukan untuk notifikasi pembayaran gaji.</small>@error('whatsapp_phone')<small class="field-error">{{ $message }}</small>@enderror</label>
                <div class="menu-form-row">
                    <label class="menu-form-field"><span>Jabatan</span><input name="position" value="{{ old('position') }}" placeholder="Barista" required maxlength="100">@error('position')<small class="field-error">{{ $message }}</small>@enderror</label>
                    <label class="menu-form-field"><span>ID karyawan</span><input name="employee_number" value="{{ old('employee_number') }}" maxlength="30">@error('employee_number')<small class="field-error">{{ $message }}</small>@enderror</label>
                </div>
                <label class="menu-form-field"><span>Shift tetap</span>
                    <select name="shift_id" required>
                        <option value="">Pilih shift</option>
                        @foreach ($shifts as $shift)
                            <option value="{{ $shift->id }}" @selected((string) old('shift_id') === (string) $shift->id) @disabled(!$shift->is_active)>{{ $shift->name }} · {{ \Illuminate\Support\Carbon::parse($shift->starts_at)->format('H:i') }}–{{ \Illuminate\Support\Carbon::parse($shift->ends_at)->format('H:i') }}{{ !$shift->is_active ? ' (Nonaktif)' : '' }}</option>
                        @endforeach
                    </select>
                    @if ($shifts->where('is_active', true)->isEmpty())<small class="menu-field-hint">Belum ada shift aktif. Buat shift sebelum menambahkan karyawan.</small>@endif
                    @error('shift_id')<small class="field-error">{{ $message }}</small>@enderror
                </label>
                <div class="menu-form-row">
                    <label class="menu-form-field"><span>Tanggal bergabung</span><input type="date" name="hired_at" value="{{ old('hired_at') }}" max="{{ today()->toDateString() }}">@error('hired_at')<small class="field-error">{{ $message }}</small>@enderror</label>
                    <label class="menu-form-field"><span>Gaji pokok (Rp)</span><input type="text" name="base_salary" value="{{ old('base_salary') }}" inputmode="numeric" data-money-input required>@error('base_salary')<small class="field-error">{{ $message }}</small>@enderror</label>
                </div>
                <label class="menu-form-field"><span>Kata sandi sementara</span><input type="password" name="password" autocomplete="new-password" minlength="12" required><small class="menu-field-hint">Minimal 12 karakter. Bagikan secara aman kepada karyawan.</small>@error('password')<small class="field-error">{{ $message }}</small>@enderror</label>
                <label class="menu-form-field"><span>Ulangi kata sandi</span><input type="password" name="password_confirmation" autocomplete="new-password" minlength="12" required></label>
                <button class="button button-primary menu-save-button" type="submit" @disabled($shifts->where('is_active', true)->isEmpty())>Simpan karyawan</button>
            </form>
        </section>
    </dialog>
@endsection
