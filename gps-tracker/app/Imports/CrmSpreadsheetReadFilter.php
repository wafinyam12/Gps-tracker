<?php

namespace App\Imports;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

class CrmSpreadsheetReadFilter implements IReadFilter
{
    private int $lastColumnIndex;

    public function __construct(string $lastColumn, private int $lastRow)
    {
        $this->lastColumnIndex = Coordinate::columnIndexFromString($lastColumn);
    }

    public function readCell($column, $row, $worksheetName = ''): bool
    {
        return $row >= 1
            && $row <= $this->lastRow
            && Coordinate::columnIndexFromString($column) <= $this->lastColumnIndex;
    }
}
