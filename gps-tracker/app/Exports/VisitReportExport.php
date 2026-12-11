<?php

namespace App\Exports;

use App\Models\VisitLog;
use App\Models\User;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class VisitReportExport extends DefaultValueBinder implements
    FromCollection,
    WithCustomValueBinder,
    WithHeadings,
    WithMapping,
    WithStyles,
    ShouldAutoSize,
    WithTitle
{
    public function __construct(
        private string $dateFrom,
        private string $dateTo,
        private ?User  $viewer = null,
        private ?int   $userId = null,
        private ?int   $teamId = null,
    ) {
    }

    public function collection()
    {
        $teamScope = $this->resolveTeamScope();

        return VisitLog::with(['user.team', 'store'])
            ->whereBetween('visit_date', [$this->dateFrom, $this->dateTo])
            ->when($this->userId, fn ($query) => $query->where('user_id', $this->userId))
            ->when($teamScope, fn ($query) => $query->whereHas('user', function ($query) use ($teamScope) {
                $query->where('team_id', $teamScope);
            }))
            ->orderBy('visit_date')
            ->orderBy('checkin_at')
            ->get();
    }

    public function headings(): array
    {
        return [
            'Tanggal',
            'Sales',
            'Employee ID',
            'Cabang',
            'Toko',
            'Kode Toko',
            'BP Code',
            'Cabang',
            'Check-in',
            'Check-out',
            'Durasi (menit)',
            'Jarak Check-in (m)',
            'Lokasi Valid',
            'Mock GPS',
            'Duplicate',
            'Dihitung Target',
            'Hasil Kunjungan',
            'Catatan',
            'Respon Penjual',
        ];
    }

    public function map($visitLog): array
    {
        $customerResponse = data_get($visitLog->form_data, 'customer_response');

        return [
            $visitLog->visit_date?->format('d/m/Y') ?? '-',
            $visitLog->user?->name ?? '-',
            $visitLog->user?->employee_id ?? '-',
            $visitLog->user?->team?->name ?? '-',
            $visitLog->store?->name ?? '-',
            $visitLog->store?->code ?? '-',
            $visitLog->store?->external_bp_code ?? '-',
            $visitLog->store?->branch ?? $visitLog->store?->area ?? '-',
            $visitLog->checkin_at?->format('H:i:s') ?? '-',
            $visitLog->checkout_at?->format('H:i:s') ?? '-',
            $visitLog->duration_minutes ?? '-',
            $visitLog->checkin_distance ? round($visitLog->checkin_distance, 1) : '-',
            $visitLog->checkin_valid ? 'Ya' : 'Tidak',
            $visitLog->is_mock_location ? 'Terdeteksi' : 'Normal',
            $visitLog->is_duplicate ? 'Ya' : 'Tidak',
            $visitLog->counted_as_target ? 'Ya' : 'Tidak',
            $this->translateResult($visitLog->visit_result),
            $visitLog->notes ?? '-',
            is_string($customerResponse) && trim($customerResponse) !== '' ? $customerResponse : '-',
        ];
    }

    public function bindValue(Cell $cell, $value)
    {
        // Keep free-form customer responses literal, including leading '=' or numeric text.
        if ($cell->getColumn() === 'S') {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->getColumnDimension('S')->setAutoSize(false)->setWidth(50);

        return [
            'S' => ['alignment' => ['wrapText' => true, 'vertical' => Alignment::VERTICAL_TOP]],
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType'   => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '1E40AF'],
                ],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ],
        ];
    }

    public function title(): string
    {
        return 'Laporan Kunjungan';
    }

    private function translateResult(?string $result): string
    {
        return match ($result) {
            'order_taken' => 'Dapat Order',
            'no_order'    => 'Tidak Ada Order',
            'closed'      => 'Toko Tutup',
            'not_found'   => 'Toko Tidak Ditemukan',
            'postponed'   => 'Ditunda',
            default       => '-',
        };
    }

    private function resolveTeamScope(): ?int
    {
        $managedTeamId = $this->viewer?->managedTeamId();

        if ($managedTeamId !== null) {
            return $managedTeamId;
        }

        return $this->teamId;
    }
}
