<?php

namespace Tests\Unit;

use App\Exports\VisitReportExport;
use App\Models\VisitLog;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VisitReportCustomerResponseTest extends TestCase
{
    #[DataProvider('responses')]
    public function test_export_handles_optional_and_legacy_customer_responses(?array $formData, string $expected): void
    {
        $visit = new VisitLog(['form_data' => $formData]);
        $visit->setRelation('user', null);
        $visit->setRelation('store', null);
        $export = new VisitReportExport('2026-12-11', '2026-12-11');

        $row = array_combine($export->headings(), $export->map($visit));

        $this->assertArrayHasKey('Respon Penjual', $row);
        $this->assertSame($expected, $row['Respon Penjual']);
    }

    public static function responses(): array
    {
        return [
            'legacy null form' => [null, '-'],
            'missing field' => [[], '-'],
            'null response' => [['customer_response' => null], '-'],
            'empty response' => [['customer_response' => ''], '-'],
            'whitespace only' => [['customer_response' => " \n\t"], '-'],
            'malformed array' => [['customer_response' => ['unexpected']], '-'],
            'malformed number' => [['customer_response' => 123], '-'],
            'zero text' => [['customer_response' => '0'], '0'],
            'multiline response' => [['customer_response' => "Harga tinggi.\nMinta diskon."], "Harga tinggi.\nMinta diskon."],
        ];
    }
}
