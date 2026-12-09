<?php

namespace App\Http\Controllers\Web;

use App\Exports\SalesSummaryExport;
use App\Exports\VisitReportExport;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Crm\CrmAnalyticsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;

class CrmDashboardController extends Controller
{
    private const LOCAL_TIMEZONE = 'Asia/Jakarta';
    private const DASHBOARD_PAGE_SIZE = 20;

    public function __construct(
        private readonly CrmAnalyticsService $crmAnalytics,
    ) {
    }

    public function index(Request $request)
    {
        $filters = $this->validatedFilters($request);
        $pageRules = [
            'daily_page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'audit_page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'branch_page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'sales_page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'store_page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'visit_page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'ping_page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ];
        $validatedPages = $request->validate($pageRules);
        $pages = array_map(
            fn ($page) => (int) ($page ?: 1),
            array_replace(array_fill_keys(array_keys($pageRules), 1), $validatedPages),
        );
        $viewer = $request->user();

        $dashboard = $this->crmAnalytics->dashboard($viewer, $filters, $pages);
        foreach ([
            'daily_trend' => 'daily_page',
            'audit_exceptions' => 'audit_page',
            'branch_performance' => 'branch_page',
            'sales_performance' => 'sales_page',
            'store_analysis' => 'store_page',
        ] as $key => $pageName) {
            $dashboard[$key] = $this->paginateCollection($dashboard[$key], $request, $pageName, $pages[$pageName]);
        }
        $dashboard['visit_details'] = $this->paginateItems(
            $dashboard['visit_details'],
            $dashboard['visit_details_total'],
            $request,
            'visit_page',
            $pages['visit_page'],
        );
        $dashboard['location_pings'] = $this->paginateItems(
            $dashboard['location_pings'],
            $dashboard['location_pings_total'],
            $request,
            'ping_page',
            $pages['ping_page'],
        );
        $teams = $this->crmAnalytics->visibleTeams($viewer);
        $salesOptions = $this->crmAnalytics->visibleUsers($viewer, $filters['team_id'] ?? null);

        return view('crm.dashboard', [
            'dashboard' => $dashboard,
            'filters' => $filters,
            'teams' => $teams,
            'salesOptions' => $salesOptions,
            'viewer' => $viewer,
        ]);
    }

    public function exportVisits(Request $request)
    {
        $filters = $this->validatedFilters($request);
        $filename = 'crm-laporan-kunjungan-'.$filters['date_from'].'-sd-'.$filters['date_to'].'.xlsx';

        return Excel::download(
            new VisitReportExport(
                dateFrom: $filters['date_from'],
                dateTo: $filters['date_to'],
                viewer: $request->user(),
                userId: $filters['user_id'] ?? null,
                teamId: $filters['team_id'] ?? null,
            ),
            $filename,
        );
    }

    public function exportSalesSummary(Request $request)
    {
        $filters = $this->validatedFilters($request);
        $filename = 'crm-summary-sales-'.$filters['date_from'].'-sd-'.$filters['date_to'].'.xlsx';

        return Excel::download(
            new SalesSummaryExport(
                dateFrom: $filters['date_from'],
                dateTo: $filters['date_to'],
                viewer: $request->user(),
                teamId: $filters['team_id'] ?? null,
                userId: $filters['user_id'] ?? null,
            ),
            $filename,
        );
    }

    private function validatedFilters(Request $request): array
    {
        $today = now(self::LOCAL_TIMEZONE);
        $defaults = [
            'date_from' => $today->copy()->startOfMonth()->toDateString(),
            'date_to' => $today->toDateString(),
            'team_id' => null,
            'user_id' => null,
        ];

        $validated = $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $filters = array_merge($defaults, array_filter($validated, fn ($value) => $value !== null && $value !== ''));

        $viewer = $request->user();
        if ($viewer?->hasRole('spv')) {
            $teamId = $viewer->team_id;
            abort_if($teamId === null, 403, 'Area Manager harus memiliki cabang.');
            abort_if($filters['team_id'] !== null && (int) $filters['team_id'] !== (int) $teamId, 403);
            abort_if($filters['user_id'] !== null && ! User::query()
                ->whereKey($filters['user_id'])
                ->where('team_id', $teamId)
                ->exists(), 403);

            $filters['team_id'] = (int) $teamId;
        }

        if (! isset($filters['date_to']) || ! $filters['date_to']) {
            $filters['date_to'] = Carbon::parse($filters['date_from'], self::LOCAL_TIMEZONE)->toDateString();
        }

        return $filters;
    }

    private function paginateCollection(Collection $items, Request $request, string $pageName, int $page): LengthAwarePaginator
    {
        return $this->paginateItems(
            $items->forPage($page, self::DASHBOARD_PAGE_SIZE)->values(),
            $items->count(),
            $request,
            $pageName,
            $page,
        );
    }

    private function paginateItems(Collection $items, int $total, Request $request, string $pageName, int $page): LengthAwarePaginator
    {
        return new LengthAwarePaginator(
            $items,
            $total,
            self::DASHBOARD_PAGE_SIZE,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
                'pageName' => $pageName,
            ],
        );
    }
}
