@extends('crm.layout')

@php
    $isEdit = $user !== null;
    $selectedRole = old('role', $formRole);
    $selectedTeamId = (string) old('team_id', $user?->team_id ?? '');
    $isCurrentUser = $isEdit && (int) auth()->id() === (int) $user->id;
@endphp

@section('title', $isEdit ? 'Edit User' : 'Tambah User')

@push('styles')
<style>
    .user-form-page { max-width: 1040px; }
    .form-heading { display: flex; align-items: flex-end; justify-content: space-between; gap: 16px; margin-bottom: 18px; }
    .form-heading h1 { margin: 0; font-size: clamp(25px, 3vw, 34px); letter-spacing: -0.035em; }
    .form-heading p { margin: 8px 0 0; color: var(--muted); line-height: 1.5; }
    .form-section { padding: 20px; margin-bottom: 14px; }
    .form-section h2 { margin: 0; font-size: 16px; }
    .section-copy { margin: 6px 0 18px; color: var(--muted); font-size: 13px; line-height: 1.5; }
    .form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 15px; }
    .form-field label { display: block; margin-bottom: 6px; color: var(--text-soft); font-size: 12px; font-weight: 650; }
    .form-field input, .form-field select { width: 100%; min-height: 42px; padding: 9px 11px; border: 1px solid var(--line-strong); border-radius: 7px; background: var(--bg-elevated); color: var(--text); }
    .form-field input:focus-visible, .form-field select:focus-visible, .user-form-page button:focus-visible, .user-form-page a:focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; }
    .password-input-row { display: flex; gap: 8px; }
    .password-input-row input { width: auto; min-width: 0; flex: 1; }
    .password-toggle { min-height: 42px; padding: 0 11px; border: 1px solid var(--line-strong); border-radius: 7px; background: var(--surface-2); color: var(--text-soft); font-size: 12px; font-weight: 650; cursor: pointer; }
    .form-field input[type="checkbox"] { width: 18px; min-height: 18px; accent-color: var(--primary-strong); }
    .field-hint { display: block; margin-top: 6px; color: var(--muted); font-size: 12px; line-height: 1.45; }
    .field-error { margin-top: 5px; color: var(--danger); font-size: 12px; }
    .field-wide { grid-column: 1 / -1; }
    .info-box { border: 1px solid var(--line); border-radius: 7px; background: var(--surface-2); padding: 12px; color: var(--text-soft); line-height: 1.5; }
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
<main class="page user-form-page">
    <header class="form-heading">
        <div>
            <h1>{{ $isEdit ? 'Edit user' : 'Tambah user' }}</h1>
            <p>{{ $isSuperAdmin ? 'Atur identitas, role, dan penempatan akun.' : 'Tambahkan akun Sales untuk cabang Anda.' }}</p>
        </div>
        <a class="btn btn-ghost" href="{{ route('crm.users.index') }}">Kembali ke daftar</a>
    </header>

    @if ($errors->any())
        <div class="notice" role="alert">Ada data yang perlu diperbaiki. Periksa kolom yang ditandai.</div>
    @endif

    <form method="POST" action="{{ $isEdit ? route('crm.users.update', $user) : route('crm.users.store') }}">
        @csrf
        @if ($isEdit) @method('PUT') @endif

        <section class="panel form-section">
            <h2>Identitas</h2>
            <p class="section-copy">Data untuk mengenali akun di aplikasi dan laporan.</p>
            <div class="form-grid">
                <div class="form-field">
                    <label for="name">Nama lengkap *</label>
                    <input id="name" name="name" value="{{ old('name', $user?->name) }}" maxlength="255" autocomplete="name" required>
                    @error('name')<div class="field-error">{{ $message }}</div>@enderror
                </div>
                <div class="form-field">
                    <label for="username">Username *</label>
                    <input id="username" name="username" value="{{ old('username', $user?->username) }}" maxlength="50" autocomplete="username" required>
                    <span class="field-hint">Gunakan huruf, angka, tanda hubung, atau garis bawah.</span>
                    @error('username')<div class="field-error">{{ $message }}</div>@enderror
                </div>
                <div class="form-field">
                    <label for="email">Email *</label>
                    <input id="email" type="email" name="email" value="{{ old('email', $user?->email) }}" maxlength="255" autocomplete="email" required>
                    @error('email')<div class="field-error">{{ $message }}</div>@enderror
                </div>
                <div class="form-field">
                    <label for="employee_id">NIK / Employee ID</label>
                    <input id="employee_id" name="employee_id" value="{{ old('employee_id', $user?->employee_id) }}" maxlength="50">
                    @error('employee_id')<div class="field-error">{{ $message }}</div>@enderror
                </div>
            </div>
        </section>

        <section class="panel form-section">
            <h2>Kontak & akses</h2>
            <p class="section-copy">Password hanya dipakai untuk masuk. Kosongkan saat edit jika tidak ingin menggantinya.</p>
            <div class="form-grid">
                <div class="form-field">
                    <label for="phone">Nomor telepon</label>
                    <input id="phone" type="tel" name="phone" value="{{ old('phone', $user?->phone) }}" maxlength="30" autocomplete="tel" placeholder="08xx atau +62xx">
                    <span class="field-hint">Nomor akan disimpan dengan awalan +62.</span>
                    @error('phone')<div class="field-error">{{ $message }}</div>@enderror
                </div>
                <div class="form-field">
                    <label for="password">{{ $isEdit ? 'Password baru' : 'Password *' }}</label>
                    <div class="password-input-row">
                        <input id="password" type="password" name="password" minlength="8" maxlength="255" autocomplete="new-password" {{ $isEdit ? '' : 'required' }}>
                        <button class="password-toggle" type="button" data-password-toggle aria-controls="password" aria-pressed="false">Tampilkan</button>
                    </div>
                    <span class="field-hint">{{ $isEdit ? 'Kosongkan jika password tidak berubah.' : 'Minimal 8 karakter.' }}</span>
                    @error('password')<div class="field-error">{{ $message }}</div>@enderror
                </div>
            </div>
        </section>

        <section class="panel form-section">
            <h2>Penugasan</h2>
            <p class="section-copy">Role menentukan akses; cabang menentukan area kerja akun.</p>
            <div class="form-grid">
                @if ($isSuperAdmin)
                    <div class="form-field">
                        <label for="role">Role *</label>
                        <select id="role" name="role" required>
                            @foreach (['sales' => 'Sales', 'spv' => 'Area Manager', 'manager' => 'Manager', 'admin' => 'Admin Cabang', 'superadmin' => 'Super Admin'] as $value => $label)
                                <option value="{{ $value }}" @selected($selectedRole === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('role')<div class="field-error">{{ $message }}</div>@enderror
                    </div>
                @else
                    <input type="hidden" name="role" value="sales">
                    <div class="form-field"><label>Role</label><div class="info-box">Sales</div></div>
                @endif

                <div class="form-field" id="sap-code-field" @if ($isSuperAdmin && !in_array($selectedRole, ['sales', 'spv'], true)) hidden @endif>
                    <label for="slpCode">Kode Sales SAP <span id="sap-required-mark">{{ $selectedRole === 'sales' ? '*' : '(opsional)' }}</span></label>
                    <input id="slpCode" name="slpCode" value="{{ old('slpCode', $user?->slpCode) }}" maxlength="50" @if ($selectedRole === 'sales') required @endif>
                    <span class="field-hint">Dipakai untuk menghubungkan akun dengan data SAP.</span>
                    @error('slpCode')<div class="field-error">{{ $message }}</div>@enderror
                </div>

                @if ($isSuperAdmin)
                    <div class="form-field" id="branch-field" @if (!in_array($selectedRole, ['sales', 'spv', 'admin'], true)) hidden @endif>
                        <label for="team_id">Cabang <span id="branch-required-mark">{{ in_array($selectedRole, ['sales', 'spv', 'admin'], true) ? '*' : '(opsional)' }}</span></label>
                        <select id="team_id" name="team_id" @if (in_array($selectedRole, ['sales', 'spv', 'admin'], true)) required @endif>
                            <option value="">Pilih cabang</option>
                            @foreach ($teamOptions as $team)
                                <option value="{{ $team->id }}" @selected($selectedTeamId === (string) $team->id)>{{ $team->name }}{{ $team->is_active ? '' : ' (nonaktif)' }}</option>
                            @endforeach
                        </select>
                        @error('team_id')<div class="field-error">{{ $message }}</div>@enderror
                    </div>
                    <div class="info-box field-wide" id="unassigned-role-info" @if (in_array($selectedRole, ['sales', 'spv', 'admin'], true)) hidden @endif>
                        Manager dan Super Admin tidak harus terikat pada cabang tertentu.
                    </div>
                @else
                    <div class="form-field">
                        <label>Cabang</label>
                        <div class="info-box">{{ $currentBranchName }}</div>
                        <span class="field-hint">Akun Sales otomatis terikat ke cabang admin ini.</span>
                        @error('team_id')<div class="field-error">{{ $message }}</div>@enderror
                    </div>
                @endif
            </div>

            @if ($isEdit && $isCurrentUser)
                <div class="status-row">
                    <div><label>Status akun</label><span class="field-hint">Akun Anda tidak dapat dinonaktifkan dari halaman ini.</span></div>
                </div>
            @else
                <div class="status-row">
                    <input type="hidden" name="is_active" value="0">
                    <input id="is_active" type="checkbox" name="is_active" value="1" @checked((bool) old('is_active', $user?->is_active ?? true))>
                    <div>
                        <label for="is_active">Akun aktif</label>
                        <span class="field-hint">User dapat masuk ke aplikasi jika status ini aktif.</span>
                    </div>
                </div>
            @endif
            @error('is_active')<div class="field-error">{{ $message }}</div>@enderror
        </section>

        <div class="form-actions">
            <div>
                @if ($isEdit && ! $isCurrentUser)
                    <button class="btn btn-danger" type="submit" form="delete-user-form">Hapus user</button>
                @endif
            </div>
            <div class="form-actions-right">
                <a class="btn btn-ghost" href="{{ route('crm.users.index') }}">Batal</a>
                <button class="btn btn-primary" type="submit">{{ $isEdit ? 'Simpan perubahan' : 'Tambah user' }}</button>
            </div>
        </div>
    </form>

    @if ($isEdit && ! $isCurrentUser)
        <form id="delete-user-form" method="POST" action="{{ route('crm.users.destroy', $user) }}" onsubmit="return confirm(@js('Hapus user '.$user->name.'? Akun akan dihapus secara lunak.'))">
            @csrf
            @method('DELETE')
        </form>
    @endif
</main>

@if ($isSuperAdmin)
    <script>
        (() => {
            const role = document.getElementById('role');
            const sapField = document.getElementById('sap-code-field');
            const sapInput = document.getElementById('slpCode');
            const sapMark = document.getElementById('sap-required-mark');
            const branchField = document.getElementById('branch-field');
            const branchInput = document.getElementById('team_id');
            const branchMark = document.getElementById('branch-required-mark');
            const unassignedInfo = document.getElementById('unassigned-role-info');

            const updateRoleFields = () => {
                const roleValue = role.value;
                const acceptsSapCode = ['sales', 'spv'].includes(roleValue);
                const requiresTeam = ['sales', 'spv', 'admin'].includes(roleValue);
                sapField.hidden = !acceptsSapCode;
                sapInput.required = roleValue === 'sales';
                sapMark.textContent = roleValue === 'sales' ? '*' : '(opsional)';
                branchField.hidden = !requiresTeam;
                branchInput.required = requiresTeam;
                branchMark.textContent = requiresTeam ? '*' : '(opsional)';
                unassignedInfo.hidden = requiresTeam;
            };

            role.addEventListener('change', updateRoleFields);
            updateRoleFields();
        })();
    </script>
@endif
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
