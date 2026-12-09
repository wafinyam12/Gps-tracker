@extends('crm.layout')

@php
    $isEdit = $team !== null;
    $canDeleteTeam = auth()->user()->hasRole('superadmin');
    $latitude = old('latitude', $team?->location?->latitude);
    $longitude = old('longitude', $team?->location?->longitude);
    $isActive = old('is_active', $team?->is_active ?? true);
@endphp

@section('title', $isEdit ? 'Edit Cabang' : 'Tambah Cabang')

@push('styles')
<style>
    .branch-form-page { max-width: 1040px; }
    .form-heading { display: flex; align-items: flex-end; justify-content: space-between; gap: 16px; margin-bottom: 18px; }
    .form-heading h1 { margin: 0; font-size: clamp(25px, 3vw, 34px); letter-spacing: -0.035em; }
    .form-heading p { margin: 8px 0 0; color: var(--muted); line-height: 1.5; }
    .form-section { padding: 20px; margin-bottom: 14px; }
    .form-section h2 { margin: 0; font-size: 16px; }
    .section-copy { margin: 6px 0 18px; color: var(--muted); font-size: 13px; line-height: 1.5; }
    .form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 15px; }
    .form-field label { display: block; margin-bottom: 6px; color: var(--text-soft); font-size: 12px; font-weight: 650; }
    .form-field input { width: 100%; min-height: 42px; padding: 9px 11px; border: 1px solid var(--line-strong); border-radius: 7px; background: var(--bg-elevated); color: var(--text); }
    .form-field input:focus-visible, .branch-form-page button:focus-visible, .branch-form-page a:focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; }
    .password-input-row { display: flex; gap: 8px; }
    .password-input-row input { width: auto; min-width: 0; flex: 1; }
    .password-toggle { min-height: 42px; padding: 0 11px; border: 1px solid var(--line-strong); border-radius: 7px; background: var(--surface-2); color: var(--text-soft); font-size: 12px; font-weight: 650; cursor: pointer; }
    .form-field input[type="checkbox"] { width: 18px; min-height: 18px; accent-color: var(--primary-strong); }
    .field-hint { display: block; margin-top: 6px; color: var(--muted); font-size: 12px; line-height: 1.45; }
    .field-error { margin-top: 5px; color: var(--danger); font-size: 12px; }
    .field-wide { grid-column: 1 / -1; }
    .status-row { display: flex; align-items: flex-start; gap: 10px; padding: 12px 0; }
    .status-row label { color: var(--text); font-weight: 650; }
    .form-actions { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin: 18px 0 36px; }
    .form-actions-right { display: flex; gap: 8px; }
    .notice { padding: 12px 14px; margin-bottom: 14px; border: 1px solid rgba(215, 122, 134, .35); border-radius: 8px; background: var(--danger-soft); color: var(--danger); line-height: 1.5; }
    .btn-danger { color: var(--danger); border-color: rgba(215, 122, 134, .35); background: var(--danger-soft); }
    .btn-danger:hover { border-color: var(--danger); background: var(--danger-soft); }
    @media (max-width: 680px) {
        .form-heading { align-items: flex-start; flex-direction: column; }
        .form-grid { grid-template-columns: 1fr; }
        .field-wide { grid-column: auto; }
        .form-section { padding: 15px; }
        .form-actions { align-items: stretch; flex-direction: column-reverse; }
        .form-actions-right { display: grid; grid-template-columns: 1fr 1fr; }
    }
</style>
@endpush

@section('content')
<main class="page branch-form-page">
    <header class="form-heading">
        <div>
            <h1>{{ $isEdit ? 'Edit cabang' : 'Tambah cabang' }}</h1>
            <p>Atur identitas, koneksi SAP, kredensial UD Portal, dan titik koordinat operasional.</p>
        </div>
        <a class="btn btn-ghost" href="{{ route('crm.branches.index') }}">Kembali ke daftar</a>
    </header>

    @if ($errors->any())
        <div class="notice" role="alert">
            @if ($errors->has('branch'))
                {{ $errors->first('branch') }}
            @else
                Ada data yang perlu diperbaiki. Periksa kolom yang ditandai.
            @endif
        </div>
    @endif

    <form method="POST" action="{{ $isEdit ? route('crm.branches.update', $team) : route('crm.branches.store') }}">
        @csrf
        @if ($isEdit) @method('PUT') @endif

        <section class="panel form-section">
            <h2>Informasi cabang</h2>
            <p class="section-copy">DB SAP dipakai saat mengambil customer dan data outstanding.</p>
            <div class="form-grid">
                <div class="form-field">
                    <label for="name">Nama cabang *</label>
                    <input id="name" name="name" value="{{ old('name', $team?->name) }}" maxlength="255" required>
                    @error('name')<div class="field-error">{{ $message }}</div>@enderror
                </div>
                <div class="form-field">
                    <label for="code">Kode cabang *</label>
                    <input id="code" name="code" value="{{ old('code', $team?->code) }}" maxlength="50" required>
                    @error('code')<div class="field-error">{{ $message }}</div>@enderror
                </div>
                <div class="form-field">
                    <label for="area">Area operasional</label>
                    <input id="area" name="area" value="{{ old('area', $team?->area) }}" maxlength="255" placeholder="Contoh: Jakarta Pusat">
                    @error('area')<div class="field-error">{{ $message }}</div>@enderror
                </div>
                <div class="form-field">
                    <label for="db_sap">DB SAP *</label>
                    <input id="db_sap" name="db_sap" value="{{ old('db_sap', $team?->db_sap) }}" maxlength="100" required>
                    <span class="field-hint">Akan disimpan dengan huruf kapital.</span>
                    @error('db_sap')<div class="field-error">{{ $message }}</div>@enderror
                </div>
            </div>
        </section>

        <section class="panel form-section">
            <h2>Akun UD Portal</h2>
            <p class="section-copy">Password tersimpan terenkripsi. Nilainya tidak ditampilkan kembali; isi hanya jika ingin menggantinya.</p>
            <div class="form-grid">
                <div class="form-field">
                    <label for="udportal_username">Username UD Portal</label>
                    <input id="udportal_username" name="udportal_username" value="{{ old('udportal_username', $team?->udportal_username) }}" maxlength="100" autocomplete="off">
                    @error('udportal_username')<div class="field-error">{{ $message }}</div>@enderror
                </div>
                <div class="form-field">
                    <label for="udportal_password">Password UD Portal</label>
                    <div class="password-input-row">
                        <input id="udportal_password" type="password" name="udportal_password" maxlength="255" autocomplete="new-password" placeholder="{{ $hasUdportalPassword ? 'Password sudah tersimpan' : 'Password akun cabang' }}">
                        <button class="password-toggle" type="button" data-password-toggle aria-controls="udportal_password" aria-pressed="false">Tampilkan</button>
                    </div>
                    @if ($hasUdportalPassword)
                        <span class="field-hint">Password saat ini tersimpan. Kosongkan untuk mempertahankannya.</span>
                    @else
                        <span class="field-hint">Wajib diisi jika username UD Portal digunakan.</span>
                    @endif
                    @error('udportal_password')<div class="field-error">{{ $message }}</div>@enderror
                </div>
                <div class="info-box field-wide">Mengosongkan username UD Portal akan menghapus username dan password tersimpan.</div>
            </div>
        </section>

        <section class="panel form-section">
            <h2>Koordinat cabang</h2>
            <p class="section-copy">Masukkan titik kantor atau titik utama operasional cabang. Koordinat dapat berupa angka desimal.</p>
            <div class="form-grid">
                <div class="form-field">
                    <label for="latitude">Latitude *</label>
                    <input id="latitude" type="number" name="latitude" value="{{ $latitude }}" min="-90" max="90" step="any" required>
                    @error('latitude')<div class="field-error">{{ $message }}</div>@enderror
                </div>
                <div class="form-field">
                    <label for="longitude">Longitude *</label>
                    <input id="longitude" type="number" name="longitude" value="{{ $longitude }}" min="-180" max="180" step="any" required>
                    @error('longitude')<div class="field-error">{{ $message }}</div>@enderror
                </div>
            </div>
        </section>

        <section class="panel form-section">
            <input type="hidden" name="is_active" value="0">
            <div class="status-row">
                <input id="is_active" type="checkbox" name="is_active" value="1" @checked((bool) $isActive)>
                <div>
                    <label for="is_active">Cabang aktif</label>
                    <span class="field-hint">Cabang aktif tersedia saat menempatkan user.</span>
                </div>
            </div>
            @error('is_active')<div class="field-error">{{ $message }}</div>@enderror
        </section>

        <div class="form-actions">
            <div>
                @if ($isEdit && $canDeleteTeam)
                    <button class="btn btn-danger" type="submit" form="delete-branch-form">Hapus cabang</button>
                @endif
            </div>
            <div class="form-actions-right">
                <a class="btn btn-ghost" href="{{ route('crm.branches.index') }}">Batal</a>
                <button class="btn btn-primary" type="submit">{{ $isEdit ? 'Simpan perubahan' : 'Tambah cabang' }}</button>
            </div>
        </div>
    </form>

    @if ($isEdit && $canDeleteTeam)
        <form id="delete-branch-form" method="POST" action="{{ route('crm.branches.destroy', $team) }}" onsubmit="return confirm(@js('Hapus cabang '.$team->name.'? Cabang yang masih memiliki anggota tidak dapat dihapus.'))">
            @csrf
            @method('DELETE')
        </form>
    @endif
</main>
<script>
    document.querySelectorAll('[data-password-toggle]').forEach((button) => {
        const input = document.getElementById(button.getAttribute('aria-controls'));
        if (!input) return;

        button.addEventListener('click', () => {
            const isVisible = input.type === 'text';
            input.type = isVisible ? 'password' : 'text';
            button.textContent = isVisible ? 'Tampilkan' : 'Sembunyikan';
            button.setAttribute('aria-pressed', String(!isVisible));
            button.setAttribute('aria-label', `${isVisible ? 'Tampilkan' : 'Sembunyikan'} password`);
        });
    });
</script>
@endsection
