<?php

namespace App\Http\Controllers\Web;

use App\Exports\CrmTeamsImportTemplateExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\TeamRequest;
use App\Models\Team;
use App\Services\Crm\CrmTeamBulkImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Maatwebsite\Excel\Facades\Excel;

class CrmTeamController extends Controller
{
    public function index(Request $request): View
    {
        $viewer = $request->user();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $teamsQuery = Team::query()->withCount('members');
        if (! $viewer->hasRole('superadmin')) {
            $teamsQuery->whereKey($viewer->team_id ?? 0);
        }

        if (! empty($filters['q'])) {
            $search = trim($filters['q']);
            $teamsQuery->where(function ($query) use ($search) {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhere('code', 'like', '%'.$search.'%')
                    ->orWhere('area', 'like', '%'.$search.'%');
            });
        }

        $teams = $teamsQuery->orderBy('name')->orderBy('id')->paginate(20)->withQueryString();
        $isSuperAdmin = $viewer->hasRole('superadmin');

        return view('crm.teams.index', compact('teams', 'filters', 'isSuperAdmin'));
    }

    public function importTemplate(): BinaryFileResponse
    {
        return Excel::download(new CrmTeamsImportTemplateExport(), 'crm-branches-import-template.xlsx');
    }

    public function import(Request $request, CrmTeamBulkImportService $importer): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'extensions:csv,xlsx', 'max:10240'],
        ]);

        $result = $importer->import($request->file('file'));
        if ($result['error_count'] > 0) {
            return redirect()->route('crm.branches.index')
                ->withErrors(['import' => "Impor dibatalkan. Ada {$result['error_count']} kesalahan; perbaiki file lalu unggah ulang. Tidak ada cabang ditambahkan."])
                ->with('import_errors', $result['errors'])
                ->with('import_error_count', $result['error_count']);
        }

        return redirect()->route('crm.branches.index')
            ->with('success', number_format($result['imported']).' cabang berhasil ditambahkan.');
    }

    public function create(): View
    {
        return view('crm.teams.form', [
            'team' => null,
            'hasUdportalPassword' => false,
        ]);
    }

    public function store(TeamRequest $request): RedirectResponse
    {
        abort_unless($request->user()->hasRole('superadmin'), 403);

        $data = $request->validated();
        $username = $this->nullableString($data['udportal_username'] ?? null);
        $password = $this->nullableString($data['udportal_password'] ?? null);

        $team = DB::transaction(fn () => Team::create([
            'name' => trim($data['name']),
            'code' => trim($data['code']),
            'area' => $this->nullableString($data['area'] ?? null),
            'db_sap' => strtoupper(trim($data['db_sap'])),
            'udportal_username' => $username,
            'udportal_password' => $username !== null ? $password : null,
            'location' => new Point(
                latitude: (float) $data['latitude'],
                longitude: (float) $data['longitude'],
            ),
            'is_active' => $request->boolean('is_active', true),
        ]));

        return redirect()->route('crm.branches.index')->with('success', "Cabang {$team->name} berhasil ditambahkan.");
    }

    public function edit(Request $request, Team $team): View
    {
        $this->assertCanManageTeam($request->user(), $team);

        return view('crm.teams.form', [
            'team' => $team,
            'hasUdportalPassword' => filled($team->udportal_password),
        ]);
    }

    public function update(TeamRequest $request, Team $team): RedirectResponse
    {
        $this->assertCanManageTeam($request->user(), $team);
        $data = $request->validated();
        $username = $this->nullableString($data['udportal_username'] ?? null);
        $password = $this->nullableString($data['udportal_password'] ?? null);

        $attributes = [
            'name' => trim($data['name']),
            'code' => trim($data['code']),
            'area' => $this->nullableString($data['area'] ?? null),
            'db_sap' => strtoupper(trim($data['db_sap'])),
            'udportal_username' => $username,
            'location' => new Point(
                latitude: (float) $data['latitude'],
                longitude: (float) $data['longitude'],
            ),
            'is_active' => $request->boolean('is_active', $team->is_active),
        ];

        if ($username === null) {
            $attributes['udportal_password'] = null;
        } elseif ($password !== null) {
            $attributes['udportal_password'] = $password;
        }

        DB::transaction(fn () => $team->update($attributes));

        return redirect()->route('crm.branches.index')->with('success', "Cabang {$team->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, Team $team): RedirectResponse
    {
        abort_unless($request->user()->hasRole('superadmin'), 403);

        $deletedTeamName = DB::transaction(function () use ($team): ?string {
            $lockedTeam = Team::query()
                ->whereKey($team->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedTeam->members()->exists()) {
                return null;
            }

            $name = $lockedTeam->name;
            $lockedTeam->delete();

            return $name;
        });

        if ($deletedTeamName === null) {
            return back()->withErrors([
                'branch' => 'Cabang yang masih memiliki anggota tidak dapat dihapus.',
            ]);
        }

        return redirect()->route('crm.branches.index')->with('success', "Cabang {$deletedTeamName} berhasil dihapus.");
    }

    private function assertCanManageTeam(\App\Models\User $viewer, Team $team): void
    {
        $canManageTeam = $viewer->hasRole('superadmin')
            || ($viewer->hasRole('admin')
                && $viewer->team_id !== null
                && (int) $viewer->team_id === (int) $team->id);

        abort_unless($canManageTeam, 403, 'Anda hanya dapat mengelola cabang sendiri.');
    }

    private function nullableString(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value !== '' ? $value : null;
    }
}
