<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ApiRequestLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class CrmSystemController extends Controller
{
    private const LOCAL_TIMEZONE = 'Asia/Jakarta';

    public function index(Request $request)
    {
        $today = now(self::LOCAL_TIMEZONE);
        $validated = $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'request_id' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
            'method' => ['nullable', 'string', 'in:GET,POST,PUT,PATCH,DELETE,OPTIONS,HEAD'],
            'route' => ['nullable', 'string', 'max:120'],
            'user_id' => ['nullable', 'integer', 'min:1'],
            'status_class' => ['nullable', 'string', 'in:2xx,3xx,4xx,5xx'],
            'per_page' => ['nullable', 'integer', 'in:25,50,100'],
        ]);

        $filters = array_merge([
            'date_from' => $today->copy()->subDays(6)->toDateString(),
            'date_to' => $today->toDateString(),
            'request_id' => null,
            'method' => null,
            'route' => null,
            'user_id' => null,
            'status_class' => null,
            'per_page' => 25,
        ], array_filter($validated, fn ($value) => $value !== null && $value !== ''));

        $query = ApiRequestLog::query();

        if ($filters['date_from']) {
            $from = Carbon::createFromFormat('Y-m-d', $filters['date_from'], self::LOCAL_TIMEZONE)
                ->startOfDay()
                ->utc();
            $query->where('occurred_at', '>=', $from);
        }

        if ($filters['date_to']) {
            $to = Carbon::createFromFormat('Y-m-d', $filters['date_to'], self::LOCAL_TIMEZONE)
                ->endOfDay()
                ->utc();
            $query->where('occurred_at', '<=', $to);
        }

        if ($filters['request_id']) {
            $query->where('request_id', $filters['request_id']);
        }

        if ($filters['method']) {
            $query->where('method', $filters['method']);
        }

        if ($filters['route']) {
            $query->where('route', 'like', '%'.$filters['route'].'%');
        }

        if ($filters['user_id']) {
            $query->where('user_id', $filters['user_id']);
        }

        if ($filters['status_class']) {
            $statusGroup = (int) $filters['status_class'][0];
            $query->whereBetween('status', [$statusGroup * 100, ($statusGroup * 100) + 99]);
        }

        $auditUnavailable = false;
        try {
            $summary = [
                'total' => (clone $query)->count(),
                'errors' => (clone $query)->where('status', '>=', 400)->count(),
                'server_errors' => (clone $query)->where('status', '>=', 500)->count(),
            ];

            $logs = $query
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->paginate((int) $filters['per_page'])
                ->withQueryString();
        } catch (Throwable) {
            $auditUnavailable = true;
            $summary = ['total' => 0, 'errors' => 0, 'server_errors' => 0];
            $logs = new LengthAwarePaginator(
                [],
                0,
                (int) $filters['per_page'],
                LengthAwarePaginator::resolveCurrentPage(),
                ['path' => $request->url(), 'query' => $request->query()],
            );
        }

        return view('crm.system.index', [
            'logs' => $logs,
            'filters' => $filters,
            'summary' => $summary,
            'healthChecks' => $this->healthChecks(),
            'auditUnavailable' => $auditUnavailable,
        ]);
    }

    private function healthChecks(): array
    {
        $checks = [
            [
                'label' => 'Aplikasi Laravel',
                'status' => 'ok',
                'message' => 'Request CRM berhasil diproses.',
                'detail' => 'Pemeriksaan berjalan saat halaman ini dimuat.',
            ],
        ];

        try {
            DB::connection()->select('select 1');
            $checks[] = [
                'label' => 'Database',
                'status' => 'ok',
                'message' => 'Koneksi dan query dasar berhasil.',
                'detail' => 'Query pemeriksaan: SELECT 1.',
            ];
        } catch (Throwable) {
            $checks[] = [
                'label' => 'Database',
                'status' => 'error',
                'message' => 'Koneksi atau query gagal.',
                'detail' => 'Periksa koneksi dan log server untuk rincian.',
            ];
        }

        $localStorageReady = is_dir(storage_path('app/private'))
            && is_writable(storage_path('app/private'))
            && is_dir(storage_path('logs'))
            && is_writable(storage_path('logs'));
        $photoDriver = (string) config('filesystems.disks.visit_photos.driver', 'local');
        $checks[] = [
            'label' => 'Storage lokal',
            'status' => $localStorageReady ? 'ok' : 'warning',
            'message' => $localStorageReady ? 'Direktori aplikasi dapat ditulis.' : 'Direktori storage/logs belum siap ditulis.',
            'detail' => 'Disk foto: '.$photoDriver.'. Konektivitas storage eksternal tidak diprobe.',
        ];

        $checks[] = $this->queueHealthCheck();

        return $checks;
    }

    private function queueHealthCheck(): array
    {
        $driver = (string) config('queue.default');
        if ($driver !== 'database') {
            return [
                'label' => 'Queue',
                'status' => 'info',
                'message' => 'Driver '.$driver.' tidak menyediakan metrik backlog pada halaman ini.',
                'detail' => 'Status proses worker tidak dapat dipastikan dari jumlah antrean.',
            ];
        }

        $jobsTable = (string) config('queue.connections.database.table', 'jobs');
        $jobsConnection = config('queue.connections.database.connection') ?: config('database.default');
        $failedDriver = (string) config('queue.failed.driver', 'database-uuids');
        $failedConnection = config('queue.failed.database') ?: $jobsConnection;
        $failedTable = (string) config('queue.failed.table', 'failed_jobs');

        try {
            if (! Schema::connection($jobsConnection)->hasTable($jobsTable)) {
                return [
                    'label' => 'Queue',
                    'status' => 'warning',
                    'message' => 'Tabel antrean belum tersedia.',
                    'detail' => 'Tabel yang dikonfigurasi: '.$jobsTable.'.',
                ];
            }

            $pending = DB::connection($jobsConnection)->table($jobsTable)->count();
            $failedTableAvailable = in_array($failedDriver, ['database', 'database-uuids'], true)
                && Schema::connection($failedConnection)->hasTable($failedTable);
            $failed = $failedTableAvailable
                ? DB::connection($failedConnection)->table($failedTable)->count()
                : null;
            $status = ($failed ?? 0) > 0 ? 'warning' : ($pending > 0 ? 'info' : 'ok');
            $message = $failed
                ? number_format($failed).' job gagal tercatat.'
                : ($pending > 0 ? number_format($pending).' job menunggu diproses.' : 'Tidak ada job tertunda.');
            $detail = 'Backlog: '.number_format($pending).'; job gagal: '.($failed === null ? 'tabel tidak tersedia' : number_format($failed)).'.';

            return [
                'label' => 'Queue database',
                'status' => $status,
                'message' => $message,
                'detail' => $detail.' Jumlah job tidak memastikan worker sedang hidup.',
            ];
        } catch (Throwable) {
            return [
                'label' => 'Queue',
                'status' => 'error',
                'message' => 'Metrik antrean tidak dapat dibaca.',
                'detail' => 'Periksa konfigurasi queue dan koneksi database.',
            ];
        }
    }
}
