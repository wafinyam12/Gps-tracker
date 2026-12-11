@extends('crm.layout')

@section('title', 'Master Toko')

@push('styles')
<style>
    .store-head, .store-filter-actions, .store-toolbar { display: flex; align-items: center; justify-content: space-between; gap: 14px; flex-wrap: wrap; }
    .store-head { margin-bottom: 20px; }
    .store-head h1 { margin: 5px 0; font-size: 27px; }
    .store-head p, .store-note { color: var(--muted); margin: 0; }
    .store-filters { padding: 18px; display: grid; grid-template-columns: minmax(200px, 2fr) repeat(3, minmax(130px, 1fr)) auto; gap: 14px; align-items: end; margin-bottom: 18px; }
    .store-filters label, .store-sync-form label { display: grid; gap: 6px; color: var(--text-soft); font-size: 12px; font-weight: 700; }
    .store-filters input, .store-filters select, .store-sync-form select { width: 100%; min-height: 40px; padding: 8px 10px; color: var(--text); background: var(--surface-2); border: 1px solid var(--line-strong); border-radius: 7px; }
    .store-sync { padding: 18px; margin-bottom: 20px; }
    .store-sync > summary { width: fit-content; list-style: none; }
    .store-sync > summary::-webkit-details-marker { display: none; }
    .store-sync > summary:focus-visible { outline: 2px solid var(--primary); outline-offset: 3px; }
    .store-sync[open] > summary { margin-bottom: 14px; }
    .store-sync-form { display: grid; grid-template-columns: 1fr 1.5fr auto; gap: 14px; align-items: end; margin: 16px 0; }
    .store-sync-results { max-height: 260px; overflow-y: auto; padding-left: 22px; line-height: 1.7; }
    .store-sync-results [data-status="success"] { color: var(--success); }
    .store-sync-results [data-status="failed"], .store-sync-results [data-status="error"] { color: var(--danger); }
    .store-sync-results [data-status="unconfirmed"] { color: var(--warning); }
    .store-sync button:disabled, .store-sync select:disabled { opacity: .6; cursor: wait; }
    .store-sync [hidden] { display: none; }
    .sales-search { position: relative; min-width: 0; font-weight: 400; }
    .store-sync-form .sales-search input, .store-filters .sales-search input { padding-right: 42px; }
    .sales-search-toggle { position: absolute; top: 1px; right: 1px; width: 36px; height: 38px; padding: 0; border: 0; border-radius: 0 6px 6px 0; color: var(--muted); background: var(--surface-2); }
    .sales-search-options { position: absolute; z-index: 25; top: calc(100% + 5px); left: 0; right: 0; max-height: 280px; overflow-y: auto; padding: 5px; border: 1px solid var(--line-strong); border-radius: 8px; background: var(--surface); box-shadow: var(--shadow); }
    .sales-search-options button { display: block; width: 100%; padding: 10px; border: 0; border-radius: 5px; color: var(--text-soft); background: transparent; text-align: left; white-space: normal; line-height: 1.5; }
    .sales-search-options button:hover, .sales-search-options .is-highlighted { background: var(--primary-soft); color: var(--primary); }
    .sales-search-options [aria-selected="true"] { font-weight: 700; }
    .sales-search-empty { margin: 8px; color: var(--muted); font-size: 12px; }
    .sales-search [hidden] { display: none; }
    .store-sync-form .sales-search input { width: 100%; min-height: 40px; padding: 8px 42px 8px 10px; color: var(--text); background: var(--surface-2); border: 1px solid var(--line-strong); border-radius: 7px; }
    .sales-search input:focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; }
    .store-list { overflow: hidden; }
    .store-list .store-toolbar { padding: 16px 18px; border-bottom: 1px solid var(--line); }
    .store-list table { min-width: 880px; }
    .store-list .store-name { font-weight: 700; }
    .store-list .store-code { color: var(--muted); font-size: 12px; margin-top: 4px; }
    .store-list .store-action { color: var(--primary); font-weight: 700; }
    .store-pagination { padding: 14px 18px; display: flex; justify-content: space-between; align-items: center; gap: 12px; }
    @media (max-width: 1050px) { .store-filters { grid-template-columns: 1fr 1fr; } }
    @media (max-width: 650px) { .store-sync-form { grid-template-columns: 1fr; } }
    @media (max-width: 550px) { .store-filters { grid-template-columns: 1fr; } }
</style>
@endpush

@section('content')
<main class="page">
    @if ($canSyncCatalog)
        <details class="panel store-sync" data-catalog-sync-panel>
            <summary class="btn btn-primary">Sync Katalog SAP</summary>
            <p class="store-note">Ambil customer dan assignment Sales terbaru dari SAP sekarang, tanpa menunggu jadwal 10 menit atau Sales membuka aplikasi.</p>
            <form class="store-sync-form" method="POST" action="{{ route('crm.stores.catalog-sync') }}" data-catalog-sync-form data-targets-url="{{ route('crm.stores.catalog-sync.targets') }}">
                @csrf
                <label>Cabang yang diperbarui
                    <select name="team_id" data-catalog-team>
                        <option value="">Semua cabang yang diizinkan</option>
                        @foreach ($syncTeams as $team)
                            <option value="{{ $team->id }}" @selected((int) ($filters['team_id'] ?? 0) === $team->id)>{{ $team->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Sales yang diperbarui
                    <select name="sales_id" data-catalog-sales aria-label="Sales yang diperbarui">
                        <option value="">Semua Sales pada cabang pilihan</option>
                        @foreach ($syncSalesUsers as $sales)
                            <option value="{{ $sales->id }}" data-team-id="{{ $sales->team_id }}" @selected((int) ($filters['sales_id'] ?? 0) === $sales->id) @if (! empty($filters['team_id']) && (int) $filters['team_id'] !== (int) $sales->team_id) hidden disabled @endif>{{ $sales->name }} · {{ $sales->team->name }} · SAP {{ $sales->sapSalesCode() }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="btn btn-primary" type="submit">Mulai Sync Sekarang</button>
            </form>
            <p class="store-note">Termasuk Sales/SPV aktif yang memiliki kode SAP. Untuk perpindahan customer antar-Sales, pilih semua Sales pada cabang tersebut. Biarkan halaman tetap terbuka selama proses.</p>
            <p role="status" aria-live="polite" data-catalog-sync-progress></p>
            <ul class="store-sync-results" aria-label="Hasil sync per Sales" data-catalog-sync-results></ul>
            <a class="btn" href="{{ request()->fullUrl() }}" data-catalog-sync-reload hidden>Muat ulang daftar toko</a>
        </details>
    @endif
    <div data-crm-live-root>
        <div class="store-head">
            <div>
                <a class="store-note" href="{{ route('crm.dashboard') }}#stores">← Analisis Toko</a>
                <h1>Master Toko</h1>
                <p>Cari toko dan periksa titik koordinat yang dipakai untuk kunjungan berikutnya.</p>
            </div>
            <span class="badge" data-crm-live-status>Memuat data terbaru otomatis</span>
        </div>

        <form class="panel store-filters" method="GET" action="{{ route('crm.stores.index') }}" data-store-filter-form>
            <label>Cari nama, kode, atau BP
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Contoh: HADI ISMANTO atau C00007670">
            </label>
            <label>Cabang
                <select name="team_id" data-catalog-team>
                    <option value="">Semua cabang yang diizinkan</option>
                    @foreach ($teams as $team)
                        <option value="{{ $team->id }}" @selected((int) ($filters['team_id'] ?? 0) === $team->id)>{{ $team->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Sales pemilik customer
                <select name="sales_id" data-catalog-sales aria-label="Sales pemilik customer">
                    <option value="">Semua Sales</option>
                    @foreach ($salesUsers as $sales)
                        <option value="{{ $sales->id }}" data-team-id="{{ $sales->team_id }}" @selected((int) ($filters['sales_id'] ?? 0) === $sales->id) @if (! empty($filters['team_id']) && (int) $filters['team_id'] !== (int) $sales->team_id) hidden disabled @endif>{{ $sales->name }} · {{ $sales->team->name }} · SAP {{ $sales->sapSalesCode() }}</option>
                    @endforeach
                </select>
            </label>
            <label>Koordinat
                <select name="location_status">
                    <option value="all" @selected(($filters['location_status'] ?? 'all') === 'all')>Semua</option>
                    <option value="filled" @selected(($filters['location_status'] ?? '') === 'filled')>Sudah ada</option>
                    <option value="empty" @selected(($filters['location_status'] ?? '') === 'empty')>Belum ada</option>
                </select>
            </label>
            <button class="btn btn-primary" type="submit">Cari Toko</button>
        </form>

        <div class="panel store-list">
            <div class="store-toolbar">
                <strong>{{ number_format($stores->total(), 0, ',', '.') }} toko</strong>
                <span class="store-note">Daftar master tidak dibatasi periode dashboard</span>
            </div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Toko</th><th>Cabang</th><th>Koordinat master</th><th>Radius</th><th>Sumber titik</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($stores as $store)
                            <tr>
                                <td><div class="store-name">{{ $store->name }}</div><div class="store-code">{{ $store->code }} / {{ $store->external_bp_code ?: '-' }}</div></td>
                                <td>{{ $store->team?->name ?: $store->branch ?: '-' }}</td>
                                <td>
                                    @if ($store->location)
                                        {{ number_format($store->location->latitude, 6, '.', '') }}, {{ number_format($store->location->longitude, 6, '.', '') }}
                                    @else
                                        <span class="badge badge-medium">Belum ada koordinat</span>
                                    @endif
                                </td>
                                <td>{{ min((int) ($store->geofence_radius ?: 50), 50) }} m</td>
                                <td>{{ match ($store->coordinate_source) { 'crm_manual' => 'Koreksi CRM', 'photo' => 'Foto visit', default => $store->location ? 'Check-in / master lama' : '-' } }}</td>
                                <td><a class="store-action" href="{{ route('crm.stores.show', $store) }}">Lihat dan atur →</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="store-note">Tidak ada toko sesuai pencarian.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="store-pagination">
                <span class="store-note">Halaman {{ $stores->currentPage() }} dari {{ max(1, $stores->lastPage()) }}</span>
                <div class="store-filter-actions">
                    @if ($stores->previousPageUrl()) <a class="btn" href="{{ $stores->previousPageUrl() }}">← Sebelumnya</a> @endif
                    @if ($stores->nextPageUrl()) <a class="btn" href="{{ $stores->nextPageUrl() }}">Berikutnya →</a> @endif
                </div>
            </div>
        </div>
    </div>
</main>
<script type="module" src="{{ asset('js/crm-store-sync.js') }}?v=20261210-sales-search"></script>
@endsection
