@extends('crm.layout')

@section('title', 'Manajemen Cabang')

@push('styles')
<style>
    .branch-page { max-width: 1400px; }
    .branch-heading { display: flex; align-items: flex-end; justify-content: space-between; gap: 20px; margin-bottom: 18px; }
    .branch-heading h1 { margin: 0; font-size: clamp(25px, 3vw, 34px); letter-spacing: -0.035em; }
    .branch-heading p { color: var(--muted); margin: 8px 0 0; max-width: 640px; line-height: 1.55; }
    .bulk-import-panel { display: grid; grid-template-columns: minmax(250px, .9fr) minmax(320px, 1.1fr); gap: 18px; align-items: center; padding: 16px; margin-bottom: 14px; }
    .bulk-import-panel h2 { margin: 0; font-size: 15px; }
    .bulk-import-panel p { color: var(--muted); margin: 6px 0 12px; font-size: 12px; line-height: 1.55; }
    .bulk-import-form { display: flex; align-items: end; gap: 10px; }
    .bulk-import-form .field { flex: 1; min-width: 0; }
    .bulk-import-form input[type="file"] { width: 100%; min-height: 42px; padding: 7px; border-radius: 7px; border: 1px solid var(--line-strong); background: var(--bg-elevated); color: var(--text); }
    .import-errors { margin: 8px 0 0; padding-left: 20px; }
    .import-errors li + li { margin-top: 4px; }
    .branch-search { display: grid; grid-template-columns: minmax(220px, 1fr) auto; align-items: end; gap: 12px; padding: 16px; margin-bottom: 14px; }
    .field label { display: block; color: var(--text-soft); font-weight: 650; font-size: 12px; margin-bottom: 6px; }
    .field input { width: 100%; min-height: 42px; padding: 9px 11px; border-radius: 7px; border: 1px solid var(--line-strong); background: var(--bg-elevated); color: var(--text); }
    .field input:focus-visible, .branch-page a:focus-visible, .branch-page button:focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; }
    .branch-count { color: var(--muted); font-size: 12px; padding: 0 3px 12px; }
    .branch-table table { min-width: 900px; }
    .branch-name { color: var(--text); font-weight: 700; }
    .branch-meta { display: block; color: var(--muted); font-size: 12px; margin-top: 4px; }
    .pill { display: inline-flex; align-items: center; min-height: 25px; padding: 4px 9px; border-radius: 999px; font-size: 11px; font-weight: 700; white-space: nowrap; }
    .pill-active { color: var(--success); background: var(--success-soft); }
    .pill-inactive { color: var(--danger); background: var(--danger-soft); }
    .row-actions { display: flex; align-items: center; flex-wrap: wrap; gap: 7px; }
    .btn-small { min-height: 32px; padding: 6px 9px; font-size: 12px; }
    .btn-danger { color: var(--danger); border-color: rgba(215, 122, 134, .35); background: var(--danger-soft); }
    .btn-danger:hover { border-color: var(--danger); background: var(--danger-soft); }
    .notice { padding: 12px 14px; margin-bottom: 14px; border: 1px solid var(--line-strong); border-radius: 8px; line-height: 1.5; }
    .notice-success { color: var(--success); background: var(--success-soft); border-color: rgba(143, 185, 160, .35); }
    .notice-error { color: var(--danger); background: var(--danger-soft); border-color: rgba(215, 122, 134, .35); }
    .empty-cell { color: var(--muted); text-align: center; padding: 34px 16px; }
    @media (max-width: 680px) {
        .branch-heading { align-items: flex-start; flex-direction: column; }
        .branch-heading .btn { width: 100%; }
        .bulk-import-panel { grid-template-columns: 1fr; }
        .bulk-import-form { align-items: stretch; flex-direction: column; }
        .bulk-import-form .btn { width: 100%; }
        .branch-search { grid-template-columns: 1fr; }
    }
</style>
@endpush

@section('content')
<main class="page branch-page">
    <header class="branch-heading">
        <div>
            <h1>Manajemen Cabang</h1>
            <p>{{ $isSuperAdmin ? 'Atur cabang, koneksi SAP, dan lokasi operasional.' : 'Lihat dan perbarui data cabang Anda.' }}</p>
        </div>
        @if ($isSuperAdmin)
            <a class="btn btn-primary" href="{{ route('crm.branches.create') }}">Tambah cabang</a>
        @endif
    </header>

    @if (session('success'))
        <div class="notice notice-success" role="status">{{ session('success') }}</div>
    @endif
    @if ($errors->has('branch'))
        <div class="notice notice-error" role="alert">{{ $errors->first('branch') }}</div>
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

    @if ($isSuperAdmin)
        <section class="panel bulk-import-panel" aria-labelledby="bulk-branch-import-title">
            <div>
                <h2 id="bulk-branch-import-title">Tambah banyak cabang</h2>
                <p>Unduh template XLSX atau unggah XLSX/CSV (maksimal 500 baris dan 10 MB). Nama, kode, DB SAP, latitude, dan longitude wajib diisi. Gunakan titik untuk desimal. Username dan password UD Portal harus diisi berpasangan. <code>is_active</code> kosong berarti aktif; gunakan 1/0, true/false, atau yes/no.</p>
                <a class="btn btn-ghost" href="{{ route('crm.branches.import-template') }}">Unduh template cabang</a>
            </div>
            <form class="bulk-import-form" method="POST" action="{{ route('crm.branches.import') }}" enctype="multipart/form-data">
                @csrf
                <div class="field">
                    <label for="branch-import-file">File XLSX atau CSV</label>
                    <input id="branch-import-file" type="file" name="file" accept=".xlsx,.csv" required>
                    @error('file')<div class="notice-error">{{ $message }}</div>@enderror
                </div>
                <button class="btn btn-primary" type="submit">Import cabang</button>
            </form>
        </section>
    @endif

    <form class="panel branch-search" method="GET" action="{{ route('crm.branches.index') }}">
        <div class="field">
            <label for="q">Cari cabang</label>
            <input id="q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Nama, kode, atau area">
        </div>
        <div class="row-actions">
            <button class="btn btn-primary" type="submit">Cari</button>
            <a class="btn btn-ghost" href="{{ route('crm.branches.index') }}">Reset</a>
        </div>
    </form>

    <div class="branch-count">Menampilkan {{ $teams->firstItem() ?? 0 }}–{{ $teams->lastItem() ?? 0 }} dari {{ number_format($teams->total()) }} cabang</div>

    <section class="panel branch-table" aria-label="Daftar cabang">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Cabang</th>
                        <th>Area</th>
                        <th>DB SAP</th>
                        <th>Anggota</th>
                        <th>Koordinat</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($teams as $team)
                        <tr>
                            <td>
                                <span class="branch-name">{{ $team->name }}</span>
                                <span class="branch-meta">{{ $team->code }}</span>
                            </td>
                            <td>{{ $team->area ?: 'Belum ditentukan' }}</td>
                            <td>{{ $team->db_sap ?: '—' }}</td>
                            <td>{{ number_format($team->members_count) }}</td>
                            <td>
                                @if ($team->hasLocation())
                                    {{ number_format((float) $team->location->latitude, 5, '.', '') }}, {{ number_format((float) $team->location->longitude, 5, '.', '') }}
                                @else
                                    <span class="muted">Belum tersimpan</span>
                                @endif
                            </td>
                            <td><span class="pill {{ $team->is_active ? 'pill-active' : 'pill-inactive' }}">{{ $team->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                            <td><div class="row-actions"><a class="btn btn-small" href="{{ route('crm.branches.edit', $team) }}">Edit</a></div></td>
                        </tr>
                    @empty
                        <tr><td class="empty-cell" colspan="7">{{ !empty($filters['q']) ? 'Tidak ada cabang yang cocok dengan pencarian.' : 'Belum ada cabang untuk ditampilkan.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($teams->hasPages())
            <div class="pagination">{{ $teams->links('crm.pagination') }}</div>
        @endif
    </section>
</main>
@endsection
