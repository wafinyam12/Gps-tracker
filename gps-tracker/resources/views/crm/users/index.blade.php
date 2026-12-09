@extends('crm.layout')

@section('title', 'Manajemen User')

@push('styles')
<style>
    .user-page { max-width: 1500px; }
    .user-heading { display: flex; align-items: flex-end; justify-content: space-between; gap: 20px; margin-bottom: 18px; }
    .user-heading h1 { margin: 0; font-size: clamp(25px, 3vw, 34px); letter-spacing: -0.035em; }
    .user-heading p { color: var(--muted); margin: 8px 0 0; max-width: 640px; line-height: 1.55; }
    .bulk-import-panel { display: grid; grid-template-columns: minmax(250px, .9fr) minmax(320px, 1.1fr); gap: 18px; align-items: center; padding: 16px; margin-bottom: 14px; }
    .bulk-import-panel h2 { margin: 0; font-size: 15px; }
    .bulk-import-panel p { color: var(--muted); margin: 6px 0 12px; font-size: 12px; line-height: 1.55; }
    .bulk-import-form { display: flex; align-items: end; gap: 10px; }
    .bulk-import-form .field { flex: 1; min-width: 0; }
    .bulk-import-form input[type="file"] { padding: 7px; }
    .import-errors { margin: 8px 0 0; padding-left: 20px; }
    .import-errors li + li { margin-top: 4px; }
    .user-filters { display: grid; grid-template-columns: minmax(210px, 2fr) repeat(3, minmax(150px, 1fr)) auto; gap: 12px; align-items: end; padding: 16px; margin-bottom: 14px; }
    .field label { display: block; color: var(--text-soft); font-weight: 650; font-size: 12px; margin-bottom: 6px; }
    .field input, .field select { width: 100%; min-height: 42px; padding: 9px 11px; border-radius: 7px; border: 1px solid var(--line-strong); background: var(--bg-elevated); color: var(--text); }
    .field input:focus-visible, .field select:focus-visible, .user-page a:focus-visible, .user-page button:focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; }
    .filter-actions, .row-actions { display: flex; align-items: center; flex-wrap: wrap; gap: 7px; }
    .filter-actions .btn { min-height: 42px; }
    .user-count { color: var(--muted); font-size: 12px; padding: 0 3px 12px; }
    .user-table table { min-width: 1020px; }
    .user-name { color: var(--text); font-weight: 700; }
    .user-meta { display: block; color: var(--muted); font-size: 12px; margin-top: 4px; overflow-wrap: anywhere; }
    .pill { display: inline-flex; align-items: center; min-height: 25px; padding: 4px 9px; border-radius: 999px; font-size: 11px; font-weight: 700; white-space: nowrap; }
    .pill-active { color: var(--success); background: var(--success-soft); }
    .pill-inactive { color: var(--danger); background: var(--danger-soft); }
    .role-pill { color: var(--primary); background: var(--primary-soft); }
    .btn-small { min-height: 32px; padding: 6px 9px; font-size: 12px; }
    .btn-danger { color: var(--danger); border-color: rgba(215, 122, 134, .35); background: var(--danger-soft); }
    .btn-danger:hover { border-color: var(--danger); background: var(--danger-soft); }
    .notice { padding: 12px 14px; margin-bottom: 14px; border: 1px solid var(--line-strong); border-radius: 8px; line-height: 1.5; }
    .notice-success { color: var(--success); background: var(--success-soft); border-color: rgba(143, 185, 160, .35); }
    .notice-error { color: var(--danger); background: var(--danger-soft); border-color: rgba(215, 122, 134, .35); }
    .empty-cell { color: var(--muted); text-align: center; padding: 34px 16px; }
    @media (max-width: 980px) { .user-filters { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 620px) {
        .user-heading { align-items: flex-start; flex-direction: column; }
        .user-heading .btn { width: 100%; }
        .bulk-import-panel { grid-template-columns: 1fr; }
        .bulk-import-form { align-items: stretch; flex-direction: column; }
        .bulk-import-form .btn { width: 100%; }
        .user-filters { grid-template-columns: 1fr; }
        .filter-actions { align-items: stretch; }
    }
</style>
@endpush

@section('content')
<main class="page user-page">
    <header class="user-heading">
        <div>
            <h1>Manajemen User</h1>
            <p>{{ $isSuperAdmin ? 'Kelola akun dan penempatan di semua cabang.' : 'Kelola akun Sales di cabang Anda.' }}</p>
        </div>
        <a class="btn btn-primary" href="{{ route('crm.users.create') }}">Tambah user</a>
    </header>

    @if (session('success'))
        <div class="notice notice-success" role="status">{{ session('success') }}</div>
    @endif
    @if ($errors->has('user'))
        <div class="notice notice-error" role="alert">{{ $errors->first('user') }}</div>
    @endif
    @if ($errors->has('import'))
        <div class="notice notice-error" role="alert">
            {{ $errors->first('import') }}
            @if (session('import_errors'))
                <ul class="import-errors">
                    @foreach (session('import_errors') as $importError)
                        <li>{{ $importError }}</li>
                    @endforeach
                </ul>
                @if ((int) session('import_error_count', 0) > count(session('import_errors')))
                    <p>Dan {{ (int) session('import_error_count') - count(session('import_errors')) }} kesalahan lainnya.</p>
                @endif
            @endif
        </div>
    @endif

    <section class="panel bulk-import-panel" aria-labelledby="bulk-user-import-title">
        <div>
            <h2 id="bulk-user-import-title">Tambah banyak user</h2>
            <p>Unduh template XLSX atau unggah XLSX/CSV (maksimal 500 baris dan 10 MB). Nama, username, email, password, dan role wajib diisi. Role: sales, spv, manager, admin, superadmin. <code>sap_sales_code</code> wajib untuk Sales. Superadmin wajib mengisi <code>branch_code</code> untuk Sales/SPV/Admin dan mengosongkannya untuk Manager/Superadmin; admin cabang hanya mengimpor Sales untuk cabangnya sendiri dan boleh mengosongkan kode cabang. <code>is_active</code> kosong berarti aktif; gunakan 1/0, true/false, atau yes/no.</p>
            <a class="btn btn-ghost" href="{{ route('crm.users.import-template') }}">Unduh template user</a>
        </div>
        <form class="bulk-import-form" method="POST" action="{{ route('crm.users.import') }}" enctype="multipart/form-data">
            @csrf
            <div class="field">
                <label for="user-import-file">File XLSX atau CSV</label>
                <input id="user-import-file" type="file" name="file" accept=".xlsx,.csv" required>
                @error('file')<div class="notice-error">{{ $message }}</div>@enderror
            </div>
            <button class="btn btn-primary" type="submit">Import user</button>
        </form>
    </section>

    <form class="panel user-filters" method="GET" action="{{ route('crm.users.index') }}">
        <div class="field">
            <label for="q">Cari user</label>
            <input id="q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Nama, username, email, atau NIK">
        </div>
        <div class="field">
            <label for="role">Role</label>
            <select id="role" name="role">
                <option value="">Semua role</option>
                @foreach (($isSuperAdmin ? ['sales' => 'Sales', 'spv' => 'Area Manager', 'manager' => 'Manager', 'admin' => 'Admin Cabang', 'superadmin' => 'Super Admin'] : ['sales' => 'Sales']) as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['role'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="all" @selected(($filters['status'] ?? 'all') === 'all')>Semua status</option>
                <option value="active" @selected(($filters['status'] ?? '') === 'active')>Aktif</option>
                <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Nonaktif</option>
            </select>
        </div>
        @if ($isSuperAdmin)
            <div class="field">
                <label for="team_id">Cabang</label>
                <select id="team_id" name="team_id">
                    <option value="">Semua cabang</option>
                    @foreach ($teamOptions as $team)
                        <option value="{{ $team->id }}" @selected((string) ($filters['team_id'] ?? '') === (string) $team->id)>{{ $team->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <div class="filter-actions">
            <button class="btn btn-primary" type="submit">Terapkan</button>
            <a class="btn btn-ghost" href="{{ route('crm.users.index') }}">Reset</a>
        </div>
    </form>

    <div class="user-count">Menampilkan {{ $users->firstItem() ?? 0 }}–{{ $users->lastItem() ?? 0 }} dari {{ number_format($users->total()) }} user</div>

    <section class="panel user-table" aria-label="Daftar user">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Cabang</th>
                        <th>Role</th>
                        <th>Terakhir aktif</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        @php
                            $role = $user->roles->first()?->name ?? 'sales';
                            $roleLabels = ['sales' => 'Sales', 'spv' => 'Area Manager', 'manager' => 'Manager', 'admin' => 'Admin Cabang', 'superadmin' => 'Super Admin'];
                            $isCurrentUser = (int) auth()->id() === (int) $user->id;
                            $toggleConfirmation = ($user->is_active ? 'Nonaktifkan' : 'Aktifkan').' user '.$user->name.'?';
                            $deleteConfirmation = 'Hapus user '.$user->name.'? Akun akan dihapus secara lunak.';
                        @endphp
                        <tr>
                            <td>
                                <span class="user-name">{{ $user->name }}</span>
                                <span class="user-meta">{{ '@'.$user->username }} · {{ $user->email }}</span>
                                @if ($user->employee_id)<span class="user-meta">NIK {{ $user->employee_id }}</span>@endif
                            </td>
                            <td>{{ $user->team?->name ?? ($role === 'superadmin' ? 'Semua cabang' : 'Tanpa cabang') }}</td>
                            <td><span class="pill role-pill">{{ $roleLabels[$role] ?? $role }}</span></td>
                            <td>{{ $user->last_seen_at?->format('d/m/Y H:i') ?? 'Belum pernah login' }}</td>
                            <td><span class="pill {{ $user->is_active ? 'pill-active' : 'pill-inactive' }}">{{ $user->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                            <td>
                                <div class="row-actions">
                                    <a class="btn btn-small" href="{{ route('crm.users.edit', $user) }}">Edit</a>
                                    @if (! $isCurrentUser)
                                        <form method="POST" action="{{ route('crm.users.toggle-active', $user) }}" onsubmit="return confirm(@js($toggleConfirmation))">
                                            @csrf
                                            @method('PATCH')
                                            <button class="btn btn-small" type="submit">{{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('crm.users.destroy', $user) }}" onsubmit="return confirm(@js($deleteConfirmation))">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-small btn-danger" type="submit">Hapus</button>
                                        </form>
                                    @else
                                        <span class="muted">Akun Anda</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="empty-cell" colspan="6">{{ count(array_filter($filters, fn ($value) => $value !== null && $value !== '' && $value !== 'all')) ? 'Tidak ada user yang cocok dengan filter.' : 'Belum ada user untuk ditampilkan.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($users->hasPages())
            <div class="pagination">{{ $users->links('crm.pagination') }}</div>
        @endif
    </section>
</main>
@endsection
