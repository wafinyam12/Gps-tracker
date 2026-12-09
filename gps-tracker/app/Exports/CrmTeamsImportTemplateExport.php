<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class CrmTeamsImportTemplateExport implements FromArray, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithTitle
{
    public function array(): array
    {
        return [];
    }

    public function headings(): array
    {
        return [
            'name',
            'code',
            'area',
            'db_sap',
            'udportal_username',
            'udportal_password',
            'latitude',
            'longitude',
            'is_active',
        ];
    }

    public function columnFormats(): array
    {
        return array_fill_keys(range('A', 'I'), NumberFormat::FORMAT_TEXT);
    }

    public function title(): string
    {
        return 'Template Cabang';
    }
}
