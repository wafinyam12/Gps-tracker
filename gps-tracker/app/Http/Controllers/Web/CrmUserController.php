<?php

namespace App\Http\Controllers\Web;

use App\Exports\CrmUsersImportTemplateExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\CrmUserRequest;
use App\Models\Team;
use App\Models\User;
use App\Services\Crm\CrmUserBulkImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Maatwebsite\Excel\Facades\Excel;

class CrmUserController extends Controller
{
    public function index(Request $request): View
    {
        $viewer = $request->user();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'in:sales,spv,manager,admin,superadmin'],
            'status' => ['nullable', 'in:all,active,inactive'],
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
        ]);
        $isSuperAdmin = $viewer->hasRole('superadmin');

        if (! $isSuperAdmin && $request->filled('team_id')) {
            abort_unless($viewer->canAccessTeamId((int) $filters['team_id']), 403);
        }

        $usersQuery = User::query()->with(['roles', 'team']);

        if ($isSuperAdmin) {
            if (! empty($filters['team_id'])) {
                $usersQuery->where('team_id', (int) $filters['team_id']);
            }
        } else {
            $usersQuery->where('team_id', $viewer->team_id ?? 0)
                ->whereHas('roles', fn ($query) => $query->where('name', 'sales'))
                ->whereDoesntHave('roles', fn ($query) => $query->where('name', '!=', 'sales'));
        }

        if (! empty($filters['role'])) {
            $usersQuery->role($filters['role']);
        }

        if (! empty($filters['q'])) {
            $search = trim($filters['q']);
            $usersQuery->where(function ($query) use ($search) {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhere('username', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%')
                    ->orWhere('employee_id', 'like', '%'.$search.'%');
            });
        }

        if (($filters['status'] ?? 'all') !== 'all') {
            $usersQuery->where('is_active', $filters['status'] === 'active');
        }

        $users = $usersQuery->orderBy('name')->orderBy('id')->paginate(20)->withQueryString();
        $teamOptions = $isSuperAdmin
            ? Team::query()->orderBy('name')->get()
            : Team::query()->whereKey($viewer->team_id ?? 0)->orderBy('name')->get();

        return view('crm.users.index', compact('users', 'filters', 'teamOptions', 'isSuperAdmin'));
    }

    public function importTemplate(): BinaryFileResponse
    {
        return Excel::download(new CrmUsersImportTemplateExport(), 'crm-users-import-template.xlsx');
    }

    public function import(Request $request, CrmUserBulkImportService $importer): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'extensions:csv,xlsx', 'max:10240'],
        ]);

        $result = $importer->import($request->file('file'), $request->user());
        if ($result['error_count'] > 0) {
            return redirect()->route('crm.users.index')
                ->withErrors(['import' => "Impor dibatalkan. Ada {$result['error_count']} kesalahan; perbaiki file lalu unggah ulang. Tidak ada user ditambahkan."])
                ->with('import_errors', $result['errors'])
                ->with('import_error_count', $result['error_count']);
        }

        return redirect()->route('crm.users.index')
            ->with('success', number_format($result['imported']).' user berhasil ditambahkan.');
    }

    public function create(Request $request): View
    {
        return view('crm.users.form', $this->formData($request->user()));
    }

    public function store(CrmUserRequest $request): RedirectResponse
    {
        $viewer = $request->user();
        $isSuperAdmin = $viewer->hasRole('superadmin');
        $isBranchAdmin = ! $isSuperAdmin && $viewer->hasRole('admin');

        if ($this->hasForeignBranchSubmission($request, $viewer)) {
            return back()->withInput($request->except(['password', 'udportal_password']))->withErrors([
                'team_id' => 'Admin cabang hanya dapat membuat user untuk cabangnya sendiri.',
            ]);
        }

        $data = $request->validated();
        $role = $data['role'];

        if ($isBranchAdmin && $role !== 'sales') {
            abort(403, 'Admin cabang hanya dapat membuat user Sales di cabangnya sendiri.');
        }

        if ($isBranchAdmin && ! $viewer->team_id) {
            return back()->withInput($request->except(['password', 'udportal_password']))->withErrors([
                'team_id' => 'Cabang admin belum ditentukan. Hubungi superadmin.',
            ]);
        }

        $teamId = $isBranchAdmin
            ? $viewer->team_id
            : (in_array($role, ['sales', 'spv', 'admin'], true) ? ($data['team_id'] ?? null) : null);
        $phone = $this->normalizePhoneNumber($data['phone'] ?? null);

        $user = DB::transaction(function () use ($data, $role, $teamId, $phone) {
            $user = User::create([
                'name' => trim($data['name']),
                'username' => strtolower(trim($data['username'])),
                'email' => trim($data['email']),
                'password' => Hash::make($data['password']),
                'phone' => $phone,
                'employee_id' => $this->nullableString($data['employee_id'] ?? null),
                'slpCode' => in_array($role, ['sales', 'spv'], true)
                    ? $this->nullableString($data['slpCode'] ?? null)
                    : null,
                'team_id' => $teamId,
                'is_active' => filter_var($data['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN),
            ]);
            $user->syncRoles([$role]);

            return $user;
        });

        return redirect()->route('crm.users.index')->with('success', "User {$user->name} berhasil ditambahkan.");
    }

    public function edit(Request $request, User $user): View
    {
        $this->assertCanManageUser($request->user(), $user);

        return view('crm.users.form', $this->formData($request->user(), $user));
    }

    public function update(CrmUserRequest $request, User $user): RedirectResponse
    {
        $viewer = $request->user();
        $this->assertCanManageUser($viewer, $user);
        $isSuperAdmin = $viewer->hasRole('superadmin');
        $isBranchAdmin = ! $isSuperAdmin && $viewer->hasRole('admin');

        if ($this->hasForeignBranchSubmission($request, $viewer)) {
            return back()->withInput($request->except(['password', 'udportal_password']))->withErrors([
                'team_id' => 'Admin cabang hanya dapat menempatkan user di cabangnya sendiri.',
            ]);
        }

        $data = $request->validated();
        $role = $data['role'];
        $isActive = $request->boolean('is_active', $user->is_active);

        if ($isBranchAdmin && $role !== 'sales') {
            abort(403, 'Admin cabang hanya dapat mengubah user Sales di cabangnya sendiri.');
        }

        if ((int) $viewer->id === (int) $user->id && ! $isActive) {
            return back()->withInput($request->except(['password', 'udportal_password']))->withErrors([
                'is_active' => 'Akun Anda tidak dapat dinonaktifkan dari halaman ini.',
            ]);
        }

        if ($isBranchAdmin && ! $viewer->team_id) {
            return back()->withInput($request->except(['password', 'udportal_password']))->withErrors([
                'team_id' => 'Cabang admin belum ditentukan. Hubungi superadmin.',
            ]);
        }

        $teamId = $isBranchAdmin
            ? $viewer->team_id
            : (in_array($role, ['sales', 'spv', 'admin'], true) ? ($data['team_id'] ?? null) : null);
        $wasActive = $user->is_active;
        $phone = $this->normalizePhoneNumber($data['phone'] ?? null);

        DB::transaction(function () use ($data, $role, $teamId, $phone, $isActive, $user) {
            $attributes = [
                'name' => trim($data['name']),
                'username' => strtolower(trim($data['username'])),
                'email' => trim($data['email']),
                'phone' => $phone,
                'employee_id' => $this->nullableString($data['employee_id'] ?? null),
                'slpCode' => in_array($role, ['sales', 'spv'], true)
                    ? $this->nullableString($data['slpCode'] ?? null)
                    : null,
                'team_id' => $teamId,
                'is_active' => $isActive,
            ];

            if (filled($data['password'] ?? null)) {
                $attributes['password'] = Hash::make($data['password']);
            }

            $user->update($attributes);

            $user->syncRoles([$role]);
        });

        if ($wasActive && ! $isActive) {
            $user->tokens()->delete();
        }

        return redirect()->route('crm.users.index')->with('success', "User {$user->name} berhasil diperbarui.");
    }

    public function toggleActive(Request $request, User $user): RedirectResponse
    {
        $this->assertCanManageUser($request->user(), $user);

        if ((int) $request->user()->id === (int) $user->id) {
            return back()->withErrors(['user' => 'Akun Anda tidak dapat dinonaktifkan dari halaman ini.']);
        }

        $user->update(['is_active' => ! $user->is_active]);
        if (! $user->is_active) {
            $user->tokens()->delete();
        }

        $message = $user->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->route('crm.users.index')->with('success', "User {$user->name} berhasil {$message}.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->assertCanManageUser($request->user(), $user);

        if ((int) $request->user()->id === (int) $user->id) {
            return back()->withErrors(['user' => 'Akun Anda tidak dapat dihapus dari halaman ini.']);
        }

        $user->tokens()->delete();
        $user->delete();

        return redirect()->route('crm.users.index')->with('success', "User {$user->name} berhasil dihapus.");
    }

    private function formData(User $viewer, ?User $user = null): array
    {
        $isSuperAdmin = $viewer->hasRole('superadmin');
        $teamsQuery = $isSuperAdmin
            ? Team::query()->where('is_active', true)
            : Team::query()->whereKey($viewer->team_id ?? 0);

        if ($user?->team_id) {
            $teamsQuery->orWhere('id', $user->team_id);
        }

        $teamOptions = $teamsQuery->orderBy('name')->get();

        return [
            'user' => $user,
            'teamOptions' => $teamOptions,
            'isSuperAdmin' => $isSuperAdmin,
            'currentBranchName' => $viewer->team?->name ?? 'Cabang belum ditentukan',
            'formRole' => $user?->roles->first()?->name ?? 'sales',
        ];
    }

    private function assertCanManageUser(User $viewer, User $target): void
    {
        if ($viewer->hasRole('superadmin')) {
            return;
        }

        $canManageSalesOnly = $viewer->hasRole('admin')
            && $viewer->team_id !== null
            && (int) $viewer->team_id === (int) $target->team_id
            && $target->hasRole('sales')
            && $target->roles()->count() === 1;

        abort_unless($canManageSalesOnly, 403, 'Admin cabang hanya dapat mengelola akun Sales di cabangnya sendiri.');
    }

    private function hasForeignBranchSubmission(Request $request, User $viewer): bool
    {
        if ($viewer->hasRole('superadmin') || ! $viewer->hasRole('admin') || ! $request->exists('team_id') || ! $request->filled('team_id')) {
            return false;
        }

        $submittedTeamId = filter_var($request->input('team_id'), FILTER_VALIDATE_INT);

        return $submittedTeamId === false
            || $viewer->team_id === null
            || (int) $submittedTeamId !== (int) $viewer->team_id;
    }

    private function normalizePhoneNumber(?string $value): string
    {
        $digits = preg_replace('/\D+/', '', trim((string) $value));
        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '62')) {
            return '+'.$digits;
        }

        if (str_starts_with($digits, '0')) {
            return '+62'.substr($digits, 1);
        }

        if (str_starts_with($digits, '8')) {
            return '+62'.$digits;
        }

        return '+'.$digits;
    }

    private function nullableString(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value !== '' ? $value : null;
    }
}
