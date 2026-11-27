<?php

namespace App\Services\Dashboard;

use App\Models\RcsaSubmission;
use App\Models\RcsaSubmissionItem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class RcsaSubmissionItemsImportService
{
    public const REQUIRED_HEADERS = [
        'category',
        'item',
        'status',
        'remarks',
        'action plan',
        'target date',
    ];

    public const ALLOWED_STATUSES = ['YES', 'NO', 'N/A', 'N/E'];

    /**
     * @return array{imported:int,submission:array<string,mixed>}
     */
    public function import(RcsaSubmission $submission, UploadedFile $file): array
    {
        $rows = $this->readRows($file);
        if ($rows === []) {
            throw new InvalidArgumentException('The file has no data rows. Add at least one checklist item under the header row.');
        }

        if (count($rows) > 2000) {
            throw new InvalidArgumentException('Too many rows. Upload at most 2000 checklist items.');
        }

        $normalized = [];
        foreach ($rows as $index => $row) {
            $line = $index + 2; // header is line 1
            $item = trim((string) ($row['item'] ?? ''));
            if ($item === '') {
                throw new InvalidArgumentException("Row {$line}: Item is required.");
            }

            $status = strtoupper(trim((string) ($row['status'] ?? 'N/E')));
            $status = str_replace(['NA', 'N.A.', 'N.A'], 'N/A', $status);
            $status = str_replace(['NE', 'N.E.', 'N.E'], 'N/E', $status);
            if (! in_array($status, self::ALLOWED_STATUSES, true)) {
                throw new InvalidArgumentException(
                    "Row {$line}: Status must be one of YES, NO, N/A, N/E. Got \"{$row['status']}\"."
                );
            }

            $targetDate = $this->normalizeDate($row['target date'] ?? null, $line);

            $normalized[] = [
                'category' => $this->nullableString($row['category'] ?? null),
                'item' => $item,
                'status' => $status,
                'remarks' => $this->nullableString($row['remarks'] ?? null),
                'action_plan' => $this->nullableString($row['action plan'] ?? null),
                'target_date' => $targetDate,
                'sort_order' => $index + 1,
            ];
        }

        DB::transaction(function () use ($submission, $normalized) {
            RcsaSubmissionItem::query()->where('rcsa_submission_id', $submission->id)->delete();

            $now = now();
            $insert = [];
            foreach ($normalized as $row) {
                $insert[] = [
                    'rcsa_submission_id' => $submission->id,
                    'category' => $row['category'],
                    'item' => $row['item'],
                    'status' => $row['status'],
                    'remarks' => $row['remarks'],
                    'action_plan' => $row['action_plan'],
                    'target_date' => $row['target_date'],
                    'sort_order' => $row['sort_order'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            foreach (array_chunk($insert, 200) as $chunk) {
                RcsaSubmissionItem::query()->insert($chunk);
            }

            $collection = collect($normalized);
            $submission->fill([
                'total_count' => $collection->count(),
                'yes_count' => $collection->where('status', 'YES')->count(),
                'no_count' => $collection->where('status', 'NO')->count(),
                'na_count' => $collection->where('status', 'N/A')->count(),
                'ne_count' => $collection->where('status', 'N/E')->count(),
            ])->save();
        });

        return [
            'imported' => count($normalized),
            'submission' => app(RcsaMonthlyReportService::class)->submissionDetail($submission->id),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function readRows(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: '');
        if (! in_array($extension, ['csv', 'xlsx', 'xls'], true)) {
            throw new InvalidArgumentException('Upload a .csv, .xlsx, or .xls file only.');
        }

        if ($extension === 'csv') {
            return $this->readCsv($file);
        }

        return $this->readSpreadsheet($file);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function readCsv(UploadedFile $file): array
    {
        $handle = fopen($file->getRealPath(), 'r');
        if ($handle === false) {
            throw new InvalidArgumentException('Unable to read the uploaded CSV file.');
        }

        $header = null;
        $rows = [];
        $rowNumber = 0;

        while (($data = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            $rowNumber++;
            if ($this->rowIsEmpty($data)) {
                continue;
            }

            if ($header === null) {
                $header = $this->mapHeader($data);
                continue;
            }

            $assoc = [];
            foreach ($header as $index => $key) {
                $assoc[$key] = $data[$index] ?? null;
            }
            $rows[] = $assoc;
        }

        fclose($handle);

        if ($header === null) {
            throw new InvalidArgumentException('CSV is empty. Row 1 must contain the required column headers.');
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function readSpreadsheet(UploadedFile $file): array
    {
        try {
            $spreadsheet = IOFactory::load($file->getRealPath());
        } catch (\Throwable $e) {
            throw new InvalidArgumentException('Unable to read the Excel file. Save as .xlsx or .csv and try again.');
        }

        $sheet = $spreadsheet->getActiveSheet();
        $matrix = $sheet->toArray(null, true, true, false);
        if ($matrix === []) {
            throw new InvalidArgumentException('Excel sheet is empty. Row 1 must contain the required column headers.');
        }

        $header = null;
        $rows = [];
        foreach ($matrix as $data) {
            $data = array_map(fn ($value) => is_string($value) ? trim($value) : $value, $data);
            if ($this->rowIsEmpty($data)) {
                continue;
            }

            if ($header === null) {
                $header = $this->mapHeader($data);
                continue;
            }

            $assoc = [];
            foreach ($header as $index => $key) {
                $assoc[$key] = $data[$index] ?? null;
            }
            $rows[] = $assoc;
        }

        if ($header === null) {
            throw new InvalidArgumentException('Excel is missing the header row.');
        }

        return $rows;
    }

    /**
     * @param  array<int, mixed>  $cells
     * @return array<int, string>
     */
    private function mapHeader(array $cells): array
    {
        $map = [];
        foreach ($cells as $index => $cell) {
            $key = $this->normalizeHeader((string) $cell);
            if ($key !== '') {
                $map[$index] = $key;
            }
        }

        $found = array_values($map);
        foreach (self::REQUIRED_HEADERS as $required) {
            if (! in_array($required, $found, true)) {
                throw new InvalidArgumentException(
                    'Missing required column "'.$this->displayHeader($required).'". '
                    .'Header row must include exactly these columns: Category, Item, Status, Remarks, Action Plan, Target Date.'
                );
            }
        }

        return $map;
    }

    private function normalizeHeader(string $header): string
    {
        $header = strtolower(trim($header));
        $header = preg_replace('/^\xEF\xBB\xBF/', '', $header) ?? $header;
        $header = str_replace(['_', '-'], ' ', $header);
        $header = preg_replace('/\s+/', ' ', $header) ?? $header;

        return match ($header) {
            'action', 'actionplan', 'action_plan' => 'action plan',
            'target', 'targetdate', 'target_date', 'due date', 'duedate' => 'target date',
            default => $header,
        };
    }

    private function displayHeader(string $normalized): string
    {
        return match ($normalized) {
            'action plan' => 'Action Plan',
            'target date' => 'Target Date',
            default => ucwords($normalized),
        };
    }

    /**
     * @param  array<int, mixed>  $row
     */
    private function rowIsEmpty(array $row): bool
    {
        foreach ($row as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    private function nullableString(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : $text;
    }

    private function normalizeDate(mixed $value, int $line): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        if (is_numeric($value)) {
            try {
                return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
            } catch (\Throwable) {
                throw new InvalidArgumentException("Row {$line}: Target Date is invalid.");
            }
        }

        $text = trim((string) $value);
        $timestamp = strtotime($text);
        if ($timestamp === false) {
            throw new InvalidArgumentException("Row {$line}: Target Date must be YYYY-MM-DD (example: 2026-12-15).");
        }

        return date('Y-m-d', $timestamp);
    }
}
