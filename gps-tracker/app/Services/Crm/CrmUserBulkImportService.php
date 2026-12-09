<?php

namespace App\Services\Crm;

use App\Models\Team;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

class CrmUserBulkImportService
{
    private const HEADERS = [
        'name', 'username', 'email', 'password', 'phone', 'employee_id',
        'role', 'sap_sales_code', 'branch_code', 'is_active',
    ];

    public function __construct(private CrmSpreadsheetRows $spreadsheetRows)
    {
    }

    /**
     * @return array{imported:int, error_count:int, errors:array<int, string>}
     */
    public function import(UploadedFile $file, User $actor): array
    {
        $read = $this->spreadsheetRows->read($file, self::HEADERS);
        if ($read['errors'] !== []) {
            return $this->failure($read['errors'], $read['error_count']);
        }

        $isSuperAdmin = $actor->hasRole('superadmin');
        $isBranchAdmin = ! $isSuperAdmin && $actor->hasRole('admin');
        $teamsByCode = Team::query()->get(['id', 'code', 'is_active'])
            ->groupBy(fn (Team $team) => strtolower(trim((string) $team->code)));
        $seen = ['username' => [], 'email' => [], 'employee_id' => [], 'slpCode' => []];
        $rowsToCreate = [];
        $errors = [];
        $errorCount = 0;

        foreach ($read['rows'] as $sourceRow) {
            $rowNumber = $sourceRow['row_number'];
            $row = $sourceRow['values'];
            $role = strtolower($this->text($row['role'] ?? null));
            $branchCode = $this->text($row['branch_code'] ?? null);
            $teamId = null;
            $rowErrors = [];

            if ($isBranchAdmin) {
                if ($role !== 'sales') {
                    $rowErrors[] = "Baris {$rowNumber}: admin cabang hanya dapat mengimpor role sales.";
                }

                if (! $actor->team_id) {
                    $rowErrors[] = "Baris {$rowNumber}: akun admin belum terikat ke cabang.";
                } else {
                    $teamId = (int) $actor->team_id;
                    if ($branchCode !== '') {
                        $matchedTeamId = $this->resolveTeamId($teamsByCode, $branchCode);
                        if ($matchedTeamId === null || $matchedTeamId !== $teamId) {
                            $rowErrors[] = "Baris {$rowNumber}: branch_code harus kosong atau sesuai cabang admin.";
                        }
                    }
                }
            } elseif ($isSuperAdmin && in_array($role, ['sales', 'spv', 'admin'], true)) {
                if ($branchCode === '') {
                    $rowErrors[] = "Baris {$rowNumber}: branch_code wajib untuk role sales, spv, dan admin.";
                } else {
                    $teamId = $this->resolveTeamId($teamsByCode, $branchCode);
                    if ($teamId === null) {
                        $rowErrors[] = "Baris {$rowNumber}: branch_code tidak ditemukan atau tidak unik.";
                    } else {
                        $team = $teamsByCode[strtolower($branchCode)]->first();
                        if (! $team->is_active) {
                            $rowErrors[] = "Baris {$rowNumber}: user hanya dapat ditempatkan ke cabang aktif.";
                        }
                    }
                }
            } elseif ($isSuperAdmin && $branchCode !== '') {
                $rowErrors[] = "Baris {$rowNumber}: branch_code harus kosong untuk role manager dan superadmin.";
            }

            $active = $this->parseActive($row['is_active'] ?? null);
            if ($active === null) {
                $rowErrors[] = "Baris {$rowNumber}: is_active harus 1/0, true/false, atau yes/no.";
                $active = true;
            }

            $phone = $this->text($row['phone'] ?? null);
            $data = [
                'name' => $this->text($row['name'] ?? null),
                'username' => strtolower($this->text($row['username'] ?? null)),
                'email' => $this->text($row['email'] ?? null),
                'password' => $this->text($row['password'] ?? null),
                'phone' => $phone !== '' ? $phone : null,
                'employee_id' => $this->nullableText($row['employee_id'] ?? null),
                'role' => $role,
                'slpCode' => $this->nullableText($row['sap_sales_code'] ?? null),
                'team_id' => $teamId,
                'is_active' => $active,
            ];

            $allowedRoles = $isSuperAdmin
                ? ['sales', 'spv', 'manager', 'admin', 'superadmin']
                : ['sales'];
            $validator = Validator::make($data, [
                'name' => ['required', 'string', 'max:255'],
                'username' => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('users', 'username')],
                'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
                'password' => ['required', 'string', 'min:8', 'max:255'],
                'phone' => ['nullable', 'string', 'max:30'],
                'employee_id' => ['nullable', 'string', 'max:50', Rule::unique('users', 'employee_id')],
                'role' => ['required', Rule::in($allowedRoles)],
                'slpCode' => [
                    Rule::requiredIf($role === 'sales'),
                    Rule::excludeIf(! in_array($role, ['sales', 'spv'], true)),
                    'nullable',
                    'string',
                    'max:50',
                    Rule::unique('users', 'slpCode')->where('team_id', $teamId)->whereNull('deleted_at'),
                ],
                'team_id' => [
                    Rule::requiredIf(in_array($role, ['sales', 'spv', 'admin'], true)),
                    'nullable',
                    'exists:teams,id',
                ],
                'is_active' => ['required', 'boolean'],
            ], [
                'required' => ':attribute wajib diisi.',
                'string' => ':attribute harus berupa teks.',
                'max.string' => ':attribute maksimal :max karakter.',
                'min.string' => ':attribute minimal :min karakter.',
                'email' => 'Format email tidak valid.',
                'alpha_dash' => 'Username hanya boleh berisi huruf, angka, tanda hubung, dan garis bawah.',
                'unique' => ':attribute sudah digunakan.',
                'in' => 'Role tidak dikenali atau tidak diizinkan.',
                'exists' => 'Cabang tidak ditemukan.',
            ], [
                'name' => 'nama',
                'username' => 'username',
                'email' => 'email',
                'password' => 'password',
                'phone' => 'nomor telepon',
                'employee_id' => 'NIK',
                'slpCode' => 'kode Sales SAP',
                'team_id' => 'cabang',
            ]);

            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $message) {
                    $rowErrors[] = "Baris {$rowNumber}: {$message}";
                }
            }

            $this->detectInFileDuplicates($data, $rowNumber, $seen, $rowErrors);
            $data['phone'] = $this->normalizePhoneNumber($data['phone']);

            if ($rowErrors !== []) {
                $errorCount += count($rowErrors);
                foreach ($rowErrors as $message) {
                    if (count($errors) < CrmSpreadsheetRows::MAX_DISPLAYED_ERRORS) {
                        $errors[] = $message;
                    }
                }

                continue;
            }

            $rowsToCreate[] = $data;
        }

        if ($errorCount > 0) {
            return $this->failure($errors, $errorCount);
        }

        try {
            DB::transaction(function () use ($rowsToCreate): void {
                foreach ($rowsToCreate as $data) {
                    $user = User::create([
                        'name' => $data['name'],
                        'username' => $data['username'],
                        'email' => $data['email'],
                        'password' => Hash::make($data['password']),
                        'phone' => $data['phone'],
                        'employee_id' => $data['employee_id'],
                        'slpCode' => $data['slpCode'],
                        'team_id' => $data['team_id'],
                        'is_active' => $data['is_active'],
                    ]);
                    $user->syncRoles([$data['role']]);
                }
            });
        } catch (Throwable) {
            return $this->failure([
                'Impor gagal disimpan. Tidak ada baris yang ditambahkan; periksa duplikasi lalu unggah ulang file.',
            ], 1);
        }

        return [
            'imported' => count($rowsToCreate),
            'error_count' => 0,
            'errors' => [],
        ];
    }

    private function detectInFileDuplicates(array $data, int $rowNumber, array &$seen, array &$errors): void
    {
        foreach (['username', 'email', 'employee_id'] as $field) {
            $value = strtolower(trim((string) ($data[$field] ?? '')));
            if ($value === '') {
                continue;
            }

            if (isset($seen[$field][$value])) {
                $errors[] = "Baris {$rowNumber}: {$field} duplikat di dalam file.";
            }
            $seen[$field][$value] = true;
        }

        $salesCode = strtolower(trim((string) ($data['slpCode'] ?? '')));
        if ($salesCode !== '' && $data['team_id'] !== null) {
            $key = $data['team_id'].'|'.$salesCode;
            if (isset($seen['slpCode'][$key])) {
                $errors[] = "Baris {$rowNumber}: kode Sales SAP duplikat pada cabang yang sama di dalam file.";
            }
            $seen['slpCode'][$key] = true;
        }
    }

    private function resolveTeamId($teamsByCode, string $code): ?int
    {
        $matches = $teamsByCode[strtolower(trim($code))] ?? collect();
        if ($matches->count() !== 1) {
            return null;
        }

        return (int) $matches->first()->id;
    }

    private function parseActive(mixed $value): ?bool
    {
        if ($value === null || trim((string) $value) === '') {
            return true;
        }

        $normalized = strtolower(trim((string) $value));
        if (in_array($normalized, ['1', 'true', 'yes'], true)) {
            return true;
        }
        if (in_array($normalized, ['0', 'false', 'no'], true)) {
            return false;
        }

        return null;
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function nullableText(mixed $value): ?string
    {
        $value = $this->text($value);

        return $value !== '' ? $value : null;
    }

    private function normalizePhoneNumber(?string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $value);
        if ($digits === '') {
            return null;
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

    private function failure(array $errors, int $errorCount): array
    {
        return [
            'imported' => 0,
            'error_count' => $errorCount,
            'errors' => array_slice($errors, 0, CrmSpreadsheetRows::MAX_DISPLAYED_ERRORS),
        ];
    }
}
