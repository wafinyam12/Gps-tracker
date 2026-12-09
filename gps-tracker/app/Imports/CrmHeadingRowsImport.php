<?php

namespace App\Imports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\WithColumnLimit;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithLimit;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithReadFilter;

class CrmHeadingRowsImport implements ToCollection, WithColumnLimit, WithHeadingRow, WithLimit, WithReadFilter
{
    public ?Collection $rows = null;

    public function __construct(private string $lastColumn = 'J')
    {
    }

    public function collection(Collection $collection): void
    {
        $this->rows = $collection;
    }

    public function limit(): int
    {
        // Includes the header plus one extra data row to detect the 500-row limit.
        return 502;
    }

    public function endColumn(): string
    {
        return $this->lastColumn;
    }

    public function readFilter(): \PhpOffice\PhpSpreadsheet\Reader\IReadFilter
    {
        return new CrmSpreadsheetReadFilter($this->lastColumn, 502);
    }
}
