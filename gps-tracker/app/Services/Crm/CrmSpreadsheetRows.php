<?php

namespace App\Services\Crm;

use App\Imports\CrmHeadingRowsImport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class CrmSpreadsheetRows
{
    public const MAX_ROWS = 500;

    public const MAX_DISPLAYED_ERRORS = 50;

    /**
     * @return array{rows: array<int, array{row_number:int, values:array<string, mixed>}>, errors: array<int, string>, error_count: int}
     */
    public function read(UploadedFile $file, array $expectedHeaders): array
    {
        try {
            $lastColumn = $this->columnName(count($expectedHeaders));
            $sheets = Excel::toCollection(new CrmHeadingRowsImport($lastColumn), $file);
        } catch (Throwable) {
            return $this->failed('File tidak dapat dibaca. Gunakan template XLSX atau CSV dari halaman CRM.');
        }

        $sheet = $sheets->first();
        if (! $sheet instanceof Collection || $sheet->isEmpty()) {
            return $this->failed('File tidak berisi baris data. Pastikan header sesuai template dan tambahkan minimal satu baris.');
        }

        $firstRow = $sheet->first();
        $presentHeaders = $firstRow instanceof Collection ? array_keys($firstRow->all()) : array_keys((array) $firstRow);
        $missingHeaders = array_values(array_diff($expectedHeaders, $presentHeaders));
        if ($missingHeaders !== []) {
            return $this->failed('Header template belum lengkap. Kolom yang belum ada: '.implode(', ', $missingHeaders).'.');
        }

        if ($sheet->count() > self::MAX_ROWS) {
            return $this->failed('Maksimal '.self::MAX_ROWS.' baris per unggahan. Hapus baris kosong tambahan atau pecah file menjadi beberapa batch.');
        }

        $rows = [];
        foreach ($sheet as $index => $row) {
            $values = $row instanceof Collection ? $row->all() : (array) $row;
            if ($this->isBlankRow($values)) {
                continue;
            }

            $rows[] = [
                'row_number' => (int) $index + 2,
                'values' => $values,
            ];
        }

        if ($rows === []) {
            return $this->failed('File tidak berisi baris data. Tambahkan minimal satu baris di bawah header template.');
        }

        if (count($rows) > self::MAX_ROWS) {
            return $this->failed('Maksimal '.self::MAX_ROWS.' baris data per unggahan. Pecah file menjadi beberapa batch.');
        }

        return [
            'rows' => $rows,
            'errors' => [],
            'error_count' => 0,
        ];
    }

    private function isBlankRow(array $values): bool
    {
        foreach ($values as $value) {
            if (is_scalar($value) && trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    private function columnName(int $columnNumber): string
    {
        $columnName = '';
        while ($columnNumber > 0) {
            $remainder = ($columnNumber - 1) % 26;
            $columnName = chr(65 + $remainder).$columnName;
            $columnNumber = intdiv($columnNumber - 1, 26);
        }

        return $columnName;
    }

    private function failed(string $message): array
    {
        return [
            'rows' => [],
            'errors' => [$message],
            'error_count' => 1,
        ];
    }
}
