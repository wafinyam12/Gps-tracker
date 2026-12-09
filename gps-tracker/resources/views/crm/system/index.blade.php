@extends('crm.layout')

@section('title', 'Audit API & Kesehatan Sistem')

@php
    $statusLabels = [
        'ok' => 'Normal',
        'info' => 'Info',
        'warning' => 'Perlu diperiksa',
        'error' => 'Gangguan',
    ];
    $fmtDateTime = fn ($value) => $value
        ? \Carbon\Carbon::parse($value)->timezone('Asia/Jakarta')->format('d/m/Y H:i:s')
        : '-';
@endphp

@push('styles')
<style>
    .system-page { display: grid; gap: 18px; }
    .system-hero { display: flex; justify-content: space-between; align-items: end; gap: 16px; }
    .system-hero h1 { margin: 0; font-size: 24px; line-height: 1.2; }
    .system-hero p { margin: 7px 0 0; color: var(--muted); line-height: 1.5; }
    .health-grid, .summary-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; }
    .health-card, .summary-card { padding: 16px; min-width: 0; }
    .health-card h2, .summary-card h2 { margin: 0; font-size: 14px; }
    .health-state { display: inline-flex; margin-top: 12px; padding: 5px 9px; border-radius: 999px; font-size: 11px; font-weight: 700; }
    .health-state-ok, .status-ok { color: var(--success); background: var(--success-soft); }
    .health-state-info, .status-info { color: var(--info); background: var(--info-soft); }
    .health-state-warning, .status-warning { color: var(--warning); background: var(--warning-soft); }
    .health-state-error, .status-error { color: var(--danger); background: var(--danger-soft); }
    .health-message { margin: 10px 0 0; color: var(--text-soft); line-height: 1.45; }
    .health-detail { margin: 6px 0 0; color: var(--muted); font-size: 12px; line-height: 1.45; overflow-wrap: anywhere; }
    .summary-card strong { display: block; margin-top: 8px; font-size: 24px; }
    .summary-card span { color: var(--muted); font-size: 12px; }
    .system-section { padding: 18px; }
    .system-section h2 { margin: 0; font-size: 18px; }
    .system-section > p { margin: 6px 0 16px; color: var(--muted); line-height: 1.5; }
    .system-filters { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; align-items: end; margin-bottom: 16px; }
    .system-field label { display: block; margin-bottom: 6px; color: var(--muted); font-size: 11px; font-weight: 700; text-transform: uppercase; }
    .system-field input, .system-field select { width: 100%; min-height: 40px; padding: 8px 10px; border: 1px solid var(--line); border-radius: 7px; background: var(--bg-elevated); color: var(--text); }
    .system-actions { display: flex; gap: 8px; align-items: center; }
    .audit-table { overflow-x: auto; }
    .audit-table table { min-width: 940px; }
    .audit-table code { color: var(--text-soft); font-size: 11px; overflow-wrap: anywhere; }
    .audit-route { display: block; margin-top: 5px; color: var(--muted); overflow-wrap: anywhere; }
    .audit-sub { display: block; margin-top: 5px; color: var(--muted); font-size: 11px; }
    .audit-status { display: inline-flex; padding: 4px 8px; border-radius: 999px; font-weight: 700; font-size: 11px; }
    .audit-details { min-width: 160px; }
    .audit-details summary { color: var(--text-soft); cursor: pointer; }
    .audit-details p { margin: 8px 0 0; color: var(--muted); font-size: 11px; line-height: 1.5; overflow-wrap: anywhere; }
    .audit-pagination { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-top: 14px; }
    @media (max-width: 980px) {
        .health-grid, .summary-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .system-filters { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 620px) {
        .system-hero { align-items: flex-start; flex-direction: column; }
        .health-grid, .summary-grid, .system-filters { grid-template-columns: 1fr; }
        .system-actions { flex-wrap: wrap; }
        .system-section { padding: 14px; }
    }
</style>
@endpush

@section('content')
<main class="page system-page">
    <section class="system-hero">
        <div>
            <h1>Audit API & Kesehatan Sistem</h1>
            <p>Log request API sejak fitur ini aktif dan pemeriksaan server saat halaman dimuat. Payload dan kredensial tidak ditampilkan.</p>
        </div>
        <a class="btn btn-ghost" href="{{ route('crm.dashboard') }}">← Kembali ke CRM</a>
    </section>

    <section class="health-grid" aria-label="Kesehatan sistem">
        @foreach ($healthChecks as $check)
            <article class="panel health-card">
                <h2>{{ $check['label'] }}</h2>
                <span class="health-state health-state-{{ $check['status'] }}">{{ $statusLabels[$check['status']] ?? $check['status'] }}</span>
                <p class="health-message">{{ $check['message'] }}</p>
                <p class="health-detail">{{ $check['detail'] }}</p>
            </article>
        @endforeach
    </section>

    <section class="summary-grid" aria-label="Ringkasan request">
        <article class="panel summary-card"><span>Request sesuai filter</span><strong>{{ number_format($summary['total']) }}</strong></article>
        <article class="panel summary-card"><span>Respons error (4xx+)</span><strong>{{ number_format($summary['errors']) }}</strong></article>
        <article class="panel summary-card"><span>Server error (5xx)</span><strong>{{ number_format($summary['server_errors']) }}</strong></article>
        <article class="panel summary-card"><span>Rentang retensi</span><strong>30 hari</strong></article>
    </section>

    <section class="panel system-section">
        <h2>Log request API</h2>
        <p>Gunakan request ID dari aplikasi untuk mencari satu transaksi dan menghubungkannya dengan log Laravel. Exception dicatat sebagai kelas exception tanpa pesan atau stack trace.</p>

        @if ($auditUnavailable)
            <div class="health-state health-state-warning" role="status">Log audit belum dapat dimuat. Periksa migrasi tabel api_request_logs dan koneksi database.</div>
        @endif

        <form class="system-filters" method="GET" action="{{ route('crm.system.index') }}">
            <div class="system-field">
                <label for="date_from">Dari tanggal</label>
                <input id="date_from" type="date" name="date_from" value="{{ $filters['date_from'] }}">
            </div>
            <div class="system-field">
                <label for="date_to">Sampai tanggal</label>
                <input id="date_to" type="date" name="date_to" value="{{ $filters['date_to'] }}">
            </div>
            <div class="system-field">
                <label for="request_id">Request ID</label>
                <input id="request_id" type="text" name="request_id" maxlength="64" value="{{ $filters['request_id'] }}" placeholder="Cari request ID">
            </div>
            <div class="system-field">
                <label for="method">Method</label>
                <select id="method" name="method">
                    <option value="">Semua method</option>
                    @foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'HEAD'] as $method)
                        <option value="{{ $method }}" @selected($filters['method'] === $method)>{{ $method }}</option>
                    @endforeach
                </select>
            </div>
            <div class="system-field">
                <label for="route">Route</label>
                <input id="route" type="text" name="route" maxlength="120" value="{{ $filters['route'] }}" placeholder="Contoh: visit/start">
            </div>
            <div class="system-field">
                <label for="user_id">User ID</label>
                <input id="user_id" type="number" min="1" name="user_id" value="{{ $filters['user_id'] }}" placeholder="ID pengguna">
            </div>
            <div class="system-field">
                <label for="status_class">Kelas status</label>
                <select id="status_class" name="status_class">
                    <option value="">Semua status</option>
                    @foreach (['2xx' => '2xx — Berhasil', '3xx' => '3xx — Pengalihan', '4xx' => '4xx — Permintaan/akses', '5xx' => '5xx — Server error'] as $value => $label)
                        <option value="{{ $value }}" @selected($filters['status_class'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="system-field">
                <label for="per_page">Baris per halaman</label>
                <select id="per_page" name="per_page">
                    @foreach ([25, 50, 100] as $amount)
                        <option value="{{ $amount }}" @selected((int) $filters['per_page'] === $amount)>{{ $amount }}</option>
                    @endforeach
                </select>
            </div>
            <div class="system-actions">
                <button class="btn btn-primary" type="submit">Terapkan filter</button>
                <a class="btn btn-ghost" href="{{ route('crm.system.index') }}">Reset</a>
            </div>
        </form>

        <div class="audit-table">
            <table>
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Request</th>
                        <th>Pengguna</th>
                        <th>Status</th>
                        <th>Durasi</th>
                        <th>Field metadata</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
                        @php
                            $statusTone = $log->status >= 500 ? 'error' : ($log->status >= 400 ? 'warning' : 'ok');
                        @endphp
                        <tr>
                            <td>{{ $fmtDateTime($log->occurred_at) }}</td>
                            <td>
                                <code>{{ $log->request_id }}</code>
                                <span class="audit-route"><strong>{{ $log->method }}</strong> {{ $log->route }}</span>
                                @if ($log->action)<span class="audit-sub">{{ $log->action }}</span>@endif
                            </td>
                            <td>
                                {{ $log->user_id ? 'User #'.$log->user_id : 'Tanpa autentikasi' }}
                                @if ($log->role)<span class="audit-sub">{{ $log->role }}</span>@endif
                            </td>
                            <td><span class="audit-status status-{{ $statusTone }}">{{ $log->status }}</span></td>
                            <td>{{ number_format((float) $log->duration_ms, 2, ',', '.') }} ms</td>
                            <td>
                                <details class="audit-details">
                                    <summary>Lihat metadata</summary>
                                    <p>Field request: {{ ($log->field_names ?? []) ? implode(', ', $log->field_names) : '—' }}</p>
                                    <p>Field validasi: {{ ($log->validation_fields ?? []) ? implode(', ', $log->validation_fields) : '—' }}</p>
                                    @if ($log->exception_class)<p>Exception: {{ $log->exception_class }}</p>@endif
                                </details>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="muted">Tidak ada request pada rentang dan filter ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="audit-pagination">
            <span class="muted">Menampilkan {{ $logs->firstItem() ?? 0 }}–{{ $logs->lastItem() ?? 0 }} dari {{ number_format($logs->total()) }} request</span>
            <div class="system-actions">
                @if ($logs->previousPageUrl()) <a class="btn" href="{{ $logs->previousPageUrl() }}">← Sebelumnya</a> @endif
                @if ($logs->nextPageUrl()) <a class="btn" href="{{ $logs->nextPageUrl() }}">Berikutnya →</a> @endif
            </div>
        </div>
    </section>
</main>
@endsection
