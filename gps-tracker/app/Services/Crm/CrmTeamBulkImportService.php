<?php

namespace App\Services\Crm;

use App\Models\Team;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Throwable;

class CrmTeamBulkImportService
{
    private const HEADERS = [
        'name', 'code', 'area', 'db_sap', 'udportal_username', 'udportal_password',
        'latitude', 'longitude', 'is_active',
    ];

    public function __construct(private CrmSpreadsheetRows $spreadsheetRows)
    {
    }

    /**
     * @return array{imported:int, error_count:int, errors:array<int, string>}
     */
    public function import(UploadedFile $file): array
    {
        $read = $this->spreadsheetRows->read($file, self::HEADERS);
        if ($read['errors'] !== []) {
            return $this->failure($read['errors'], $read['error_count']);
        }

        $seen = ['name' => [], 'code' => [], 'db_sap' => []];
        $rowsToCreate = [];
        $errors = [];
        $errorCount = 0;

        foreach ($read['rows'] as $sourceRow) {
            $rowNumber = $sourceRow['row_number'];
            $row = $sourceRow['values'];
            $name = $this->text($row['name'] ?? null);
            $code = $this->text($row['code'] ?? null);
            $dbSap = strtoupper($this->text($row['db_sap'] ?? null));
            $username = $this->nullableText($row['udportal_username'] ?? null);
            $password = $this->secretText($row['udportal_password'] ?? null);
            $active = $this->parseActive($row['is_active'] ?? null);
            $rowErrors = [];

            if ($active === null) {
                $rowErrors[] = "Baris {$rowNumber}: is_active harus 1/0, true/false, atau yes/no.";
                $active = true;
            }

            $data = [
                'name' => $name,
                'code' => $code,
                'area' => $this->nullableText($row['area'] ?? null),
                'db_sap' => $dbSap,
                'udportal_username' => $username,
                'udportal_password' => $password,
                'latitude' => $this->text($row['latitude'] ?? null),
                'longitude' => $this->text($row['longitude'] ?? null),
                'is_active' => $active,
            ];

            $validator = Validator::make($data, [
                'name' => ['required', 'string', 'max:255', Rule::unique('teams', 'name')],
                'code' => ['required', 'string', 'max:50', Rule::unique('teams', 'code')],
                'area' => ['nullable', 'string', 'max:255'],
                'db_sap' => ['required', 'string', 'max:100', Rule::unique('teams', 'db_sap')],
                'udportal_username' => [
                    Rule::requiredIf(fn () => filled($data['udportal_password'])),
                    'nullable',
                    'string',
                    'max:100',
                ],
                'udportal_password' => [
                    Rule::requiredIf(fn () => filled($data['udportal_username'])),
                    'nullable',
                    'string',
                    'max:255',
                ],
                'latitude' => ['required', 'numeric', 'between:-90,90'],
                'longitude' => ['required', 'numeric', 'between:-180,180'],
                'is_active' => ['required', 'boolean'],
            ], [
                'required' => ':attribute wajib diisi.',
                'string' => ':attribute harus berupa teks.',
                'max.string' => ':attribute maksimal :max karakter.',
                'unique' => ':attribute sudah digunakan.',
                'numeric' => ':attribute harus berupa angka desimal dengan titik.',
                'between.numeric' => ':attribute di luar rentang yang diizinkan.',
            ], [
                'name' => 'nama cabang',
                'code' => 'kode cabang',
                'area' => 'area',
                'db_sap' => 'DB SAP',
                'udportal_username' => 'username UD Portal',
                'udportal_password' => 'password UD Portal',
                'latitude' => 'latitude',
                'longitude' => 'longitude',
            ]);

            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $message) {
                    $rowErrors[] = "Baris {$rowNumber}: {$message}";
                }
            }

            $this->detectInFileDuplicates($data, $rowNumber, $seen, $rowErrors);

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
                    Team::create([
                        'name' => $data['name'],
                        'code' => $data['code'],
                        'area' => $data['area'],
                        'db_sap' => $data['db_sap'],
                        'udportal_username' => $data['udportal_username'],
                        'udportal_password' => $data['udportal_username'] !== null ? $data['udportal_password'] : null,
                        'location' => new Point(
                            latitude: (float) $data['latitude'],
                            longitude: (float) $data['longitude'],
                        ),
                        'is_active' => $data['is_active'],
                    ]);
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
        foreach (['name', 'code', 'db_sap'] as $field) {
            $value = strtolower(trim((string) ($data[$field] ?? '')));
            if ($value === '') {
                continue;
            }

            if (isset($seen[$field][$value])) {
                $errors[] = "Baris {$rowNumber}: {$field} duplikat di dalam file.";
            }
            $seen[$field][$value] = true;
        }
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

    private function secretText(mixed $value): ?string
    {
        if (! is_scalar($value) || trim((string) $value) === '') {
            return null;
        }

        return (string) $value;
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
