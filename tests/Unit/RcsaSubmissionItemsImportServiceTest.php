<?php

namespace Tests\Unit;

use App\Services\Dashboard\RcsaSubmissionItemsImportService;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class RcsaSubmissionItemsImportServiceTest extends TestCase
{
    public function test_header_mapping_requires_all_columns(): void
    {
        $service = new RcsaSubmissionItemsImportService;
        $method = new ReflectionMethod($service, 'mapHeader');
        $method->setAccessible(true);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Missing required column');
        $method->invoke($service, ['Category', 'Item', 'Status']);
    }

    public function test_header_mapping_accepts_required_columns_in_any_order(): void
    {
        $service = new RcsaSubmissionItemsImportService;
        $method = new ReflectionMethod($service, 'mapHeader');
        $method->setAccessible(true);

        $map = $method->invoke($service, [
            'Target Date',
            'Status',
            'Item',
            'Action Plan',
            'Remarks',
            'Category',
        ]);

        $this->assertContains('item', $map);
        $this->assertContains('status', $map);
        $this->assertContains('action plan', $map);
    }

    public function test_csv_reader_parses_template_shape(): void
    {
        $csv = "Category,Item,Status,Remarks,Action Plan,Target Date\n"
            ."Credit Risk,Loan review,YES,Done,,2026-12-15\n"
            ."Ops,Incident log,NO,Pending,Fix it,2026-12-20\n";

        $path = tempnam(sys_get_temp_dir(), 'rcsa');
        file_put_contents($path, $csv);
        $file = new UploadedFile($path, 'template.csv', 'text/csv', null, true);

        $service = new RcsaSubmissionItemsImportService;
        $method = new ReflectionMethod($service, 'readCsv');
        $method->setAccessible(true);
        $rows = $method->invoke($service, $file);

        $this->assertCount(2, $rows);
        $this->assertSame('Loan review', $rows[0]['item']);
        $this->assertSame('NO', $rows[1]['status']);

        @unlink($path);
    }
}
