<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class CrmUsersImportTemplateExport implements FromArray, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithTitle
{
    public function array(): array
    {
        return [];
    }

    public function headings(): array
    {
        return [
            'name',
            'username',
            'email',
            'password',
            'phone',
            'employee_id',
            'role',
            'sap_sales_code',
            'branch_code',
            'is_active',
        ];
    }

    public function columnFormats(): array
    {
        return array_fill_keys(range('A', 'J'), NumberFormat::FORMAT_TEXT);
    }

    public function title(): string
    {
        return 'Template User';
    }
}
