<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\SapCoordinateSync;
use App\Models\Store;
use App\Models\Team;
use App\Models\User;
use App\Models\VisitLog;
use App\Models\VisitPhoto;
use App\Services\MasterData\StoreCatalogSyncService;
use App\Services\Stores\StoreCoordinateService;
use App\Services\Visits\VisitPhotoUrlService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use MatanYadaev\EloquentSpatial\Objects\Point;

class CrmStoreController extends Controller
{
    public function __construct(
        private readonly StoreCoordinateService $coordinates,
        private readonly VisitPhotoUrlService $photoUrls,
    ) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'sales_id' => ['nullable', 'integer', 'min:1'],
            'location_status' => ['nullable', 'in:all,filled,empty'],
        ]);
        $viewer = $request->user();
        $query = $this->visibleStores($request);
        $search = trim((string) ($filters['q'] ?? ''));

        if ($search !== '') {
            $query->where(function (Builder $query) use ($search) {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhere('code', 'like', '%'.$search.'%')
                    ->orWhere('external_bp_code', 'like', '%'.$search.'%');
            });
        }

        if (! empty($filters['team_id'])) {
            abort_unless($viewer->canAccessTeamId((int) $filters['team_id']), 403);
            $query->where('team_id', (int) $filters['team_id']);
        }

        $locationStatus = $filters['location_status'] ?? 'all';
        if ($locationStatus === 'filled') {
            $query->whereNotNull('location');
        } elseif ($locationStatus === 'empty') {
            $query->whereNull('location');
        }

        $salesUsers = $this->catalogSales($viewer)->orderBy('name')->orderBy('id')->get();
        if (! empty($filters['sales_id'])) {
            $sales = $salesUsers->firstWhere('id', (int) $filters['sales_id']);
            abort_unless($sales && (empty($filters['team_id']) || (int) $sales->team_id === (int) $filters['team_id']), 404);
            $query->where('master_source', 'sap_outstanding_receivable')
                ->where('team_id', $sales->team_id)
                ->where('sap_slp_code', $sales->sapSalesCode());
        }

        $stores = $query->with('team')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();
        $teams = Team::query()
            ->when(! $viewer->canAccessAllBranches(), fn (Builder $query) => $query->where('id', $viewer->team_id ?? 0))
            ->orderBy('name')
            ->get();

        $canSyncCatalog = $viewer->is_active && $viewer->hasAnyRole(['admin', 'superadmin']);
        $syncTeams = $teams->filter(fn (Team $team) => $viewer->hasRole('superadmin') || (int) $team->id === (int) $viewer->team_id);
        $syncSalesUsers = $salesUsers->filter(fn (User $sales) => $viewer->hasRole('superadmin') || (int) $sales->team_id === (int) $viewer->team_id);

        return view('crm.stores.index', compact('stores', 'filters', 'teams', 'viewer', 'salesUsers', 'canSyncCatalog', 'syncTeams', 'syncSalesUsers'));
    }

    public function catalogSyncTargets(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'team_id' => ['nullable', 'integer', 'min:1'],
            'sales_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = $this->catalogSales($request->user(), forSync: true);
        if (! empty($filters['team_id'])) {
            abort_unless($request->user()->hasRole('superadmin') || (int) $request->user()->team_id === (int) $filters['team_id'], 403);
            $query->where('team_id', (int) $filters['team_id']);
        }
        $salesUsers = ! empty($filters['sales_id'])
            ? collect([$query->whereKey((int) $filters['sales_id'])->firstOrFail()])
            : $query->orderBy('id')->get();

        return response()->json(['data' => $salesUsers
            ->unique(fn (User $sales) => $sales->team_id.'|'.$sales->sapSalesCode())
            ->values()
            ->map(fn (User $sales) => [
                'id' => $sales->id,
                'name' => $sales->name,
                'team_id' => $sales->team_id,
                'team_name' => $sales->team->name,
                'sap_sales_code' => $sales->sapSalesCode(),
            ])])->header('Cache-Control', 'no-store');
    }

    public function syncCatalog(Request $request, StoreCatalogSyncService $catalog): JsonResponse
    {
        $values = $request->validate([
            'sales_id' => ['required', 'integer', 'min:1'],
            'team_id' => ['nullable', 'integer', 'min:1'],
            'sap_sales_code' => ['sometimes', 'required', 'string', 'max:255'],
        ]);
        // Resolve the current identity and authorization again, even for a batch
        // whose target list was loaded before this account changed.
        $query = $this->catalogSales($request->user(), forSync: true);
        if (! empty($values['team_id'])) {
            abort_unless($request->user()->hasRole('superadmin') || (int) $request->user()->team_id === (int) $values['team_id'], 403);
            $query->where('team_id', (int) $values['team_id']);
        }
        $sales = $query->whereKey((int) $values['sales_id'])->firstOrFail();
        if (isset($values['sap_sales_code'])) {
            abort_unless($sales->sapSalesCode() === trim($values['sap_sales_code']), 404);
        }

        return response()->json(['data' => [
            'sales_id' => $sales->id,
            'sales_name' => $sales->name,
            ...$catalog->refreshForUser($sales, force: true),
        ]])->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, Store $store)
    {
        $viewer = $request->user();
        $this->assertVisible($viewer, $store);

        $recentVisits = VisitLog::query()
            ->where('store_id', $store->id)
            ->with('user')
            ->latest('checkin_at')
            ->limit(8)
            ->get();
        $recentPhotos = VisitPhoto::query()
            ->whereHas('visitLog', fn (Builder $query) => $query->where('store_id', $store->id))
            ->with('visitLog.user')
            ->latest('taken_at')
            ->latest('id')
            ->limit(12)
            ->get();
        $photoPreviewUrls = $recentPhotos->mapWithKeys(fn (VisitPhoto $photo) => [
            $photo->id => $this->photoUrls->temporaryPreviewUrl($photo),
        ]);
        $coordinateChanges = $store->coordinateChanges()
            ->with(['actor', 'photo'])
            ->latest('id')
            ->limit(20)
            ->get();
        $sapSync = SapCoordinateSync::query()
            ->where('store_id', $store->id)
            ->latest('id')
            ->first();
        $canEdit = $viewer->hasAnyRole(['admin', 'superadmin']);

        return view('crm.stores.show', compact(
            'store', 'viewer', 'recentVisits', 'recentPhotos', 'photoPreviewUrls', 'coordinateChanges', 'sapSync', 'canEdit',
        ));
    }

    public function update(Request $request, Store $store)
    {
        $viewer = $request->user();
        $this->assertVisible($viewer, $store);
        abort_unless($viewer->hasAnyRole(['admin', 'superadmin']), 403);

        $values = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'geofence_radius' => ['required', 'integer', 'between:1,50'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'photo_id' => ['nullable', 'integer', 'exists:visit_photos,id'],
        ]);

        $photo = null;
        if (! empty($values['photo_id'])) {
            $photo = VisitPhoto::query()->with('visitLog')->findOrFail($values['photo_id']);
            if ((int) $photo->visitLog?->store_id !== (int) $store->id || ! $photo->location) {
                throw ValidationException::withMessages([
                    'photo_id' => 'Foto harus berasal dari toko ini dan memiliki koordinat.',
                ]);
            }
        }

        $this->coordinates->setManual(
            $store,
            $viewer,
            new Point((float) $values['latitude'], (float) $values['longitude']),
            (int) $values['geofence_radius'],
            $values['reason'],
            $photo,
        );

        return redirect()->route('crm.stores.show', $store)
            ->with('status', 'Koordinat master toko berhasil disimpan.');
    }

    private function visibleStores(Request $request): Builder
    {
        $viewer = $request->user();

        return Store::query()
            ->when(! $viewer->canAccessAllBranches(), fn (Builder $query) => $query->where('team_id', $viewer->team_id ?? 0));
    }

    private function catalogSales(User $viewer, bool $forSync = false): Builder
    {
        return User::query()->with('team')
            ->where('is_active', true)
            ->whereNotNull('team_id')
            ->whereNotNull('slpCode')
            ->whereRaw("TRIM(slpCode) <> ''")
            ->whereHas('team', fn (Builder $query) => $query->whereNotNull('db_sap')->whereRaw("TRIM(db_sap) <> ''"))
            ->whereHas('roles', fn (Builder $query) => $query->whereIn('name', ['sales', 'spv']))
            ->when(! ($forSync ? $viewer->hasRole('superadmin') : $viewer->canAccessAllBranches()), fn (Builder $query) => $query->where('team_id', $viewer->team_id ?? 0));
    }

    private function assertVisible($viewer, Store $store): void
    {
        abort_unless($viewer->canAccessTeamId($store->team_id), 404);
    }
}
