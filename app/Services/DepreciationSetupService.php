<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use DateTimeImmutable;
use PDO;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use RuntimeException;
use Throwable;

/**
 * Bulk creation of depreciation schedules by Finance.
 *
 * The uploaded workbook and its amounts are never stored. The preview
 * sends the values back to the browser, and every value is validated
 * again when Finance confirms.
 */
class DepreciationSetupService
{
    public const MAX_ROWS = 2000;

    private const HEADERS = [
        'Asset Code',
        'FFE Number',
        'Asset Name',
        'Purchase Cost',
        'Purchase Date',
        'Useful Life (Years)',
        'Salvage Value',
        'Depreciation Start Date',
        'Accumulated Depreciation',
    ];

    private const BLOCKED_STATUSES = [
        'disposed',
        'for disposal',
        'lost',
        'retired',
    ];

    private PDO $db;
    private AuthorizationService $authorization;

    public function __construct()
    {
        $this->db = Database::connection();
        $this->authorization = new AuthorizationService();
    }

    /**
     * Assets without any schedule, split by whether they have a price.
     */
    public function getPendingAssets(): array
    {
        $this->authorize();

        $ready = [];
        $withoutCost = [];

        foreach ($this->loadAssets() as $asset) {
            if (
                (int) $asset['schedule_count'] > 0
                || $this->isBlockedStatus($asset)
            ) {
                continue;
            }

            if ((float) $asset['purchase_cost'] > 0) {
                $ready[] = $asset;
            } else {
                $withoutCost[] = $asset;
            }
        }

        return [
            'ready' => $ready,
            'without_cost' => $withoutCost,
        ];
    }

    public function buildTemplate(): Spreadsheet
    {
        $assets = $this->getPendingAssets()['ready'];

        $workbook = new Spreadsheet();
        $sheet = $workbook->getActiveSheet();
        $sheet->setTitle('Depreciation Setup');
        $sheet->fromArray(self::HEADERS, null, 'A1');

        $row = 2;

        foreach ($assets as $asset) {
            $texts = [
                'A' => $asset['asset_code'],
                'B' => $asset['finance_ffe_number'],
                'C' => $asset['asset_name'],
            ];

            foreach ($texts as $column => $text) {
                $sheet->setCellValueExplicit(
                    $column . $row,
                    (string) $text,
                    DataType::TYPE_STRING
                );
            }

            $sheet->setCellValue('D' . $row, (float) $asset['purchase_cost']);
            $sheet->setCellValue('G' . $row, (float) $asset['salvage_value']);

            if ($asset['useful_life_years'] !== null) {
                $sheet->setCellValue(
                    'F' . $row,
                    (float) $asset['useful_life_years']
                );
            }

            if (!empty($asset['purchase_date'])) {
                $serial = ExcelDate::PHPToExcel(
                    new DateTimeImmutable((string) $asset['purchase_date'])
                );

                $sheet->setCellValue('E' . $row, $serial);
                $sheet->setCellValue('H' . $row, $serial);
            }

            $row++;
        }

        $last = max(2, $row - 1);

        $sheet->getStyle('A1:I1')->getFont()->setBold(true)
            ->getColor()->setRGB('FFFFFF');
        $sheet->getStyle('A1:I1')->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setRGB('007472');
        $sheet->getStyle("F2:I{$last}")->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setRGB('FFF8D6');

        foreach (['D', 'G', 'I'] as $column) {
            $sheet->getStyle("{$column}2:{$column}{$last}")
                ->getNumberFormat()->setFormatCode('#,##0.00');
        }

        foreach (['E', 'H'] as $column) {
            $sheet->getStyle("{$column}2:{$column}{$last}")
                ->getNumberFormat()->setFormatCode('yyyy-mm-dd');
        }

        $widths = [
            'A' => 18, 'B' => 18, 'C' => 36, 'D' => 16, 'E' => 15,
            'F' => 20, 'G' => 16, 'H' => 24, 'I' => 26,
        ];

        foreach ($widths as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }

        $sheet->freezePane('D2');

        $guide = $workbook->createSheet();
        $guide->setTitle('Guide');
        $guide->getColumnDimension('A')->setWidth(110);
        $guide->fromArray([
            ['Fill in the yellow columns only.'],
            ['Accumulated Depreciation: the total already recorded up to the "as of" date you choose on the page.'],
            ['Type 0 for an asset with no recorded depreciation. Rows left blank in this column are skipped.'],
            ['Dates: use an Excel date or type YYYY-MM-DD.'],
            ['Do not change Asset Code or Purchase Cost. If a cost is wrong, ask the Property Custodian to correct it first.'],
        ], null, 'A1');

        $workbook->setActiveSheetIndex(0);

        return $workbook;
    }

    /**
     * Read the workbook. Nothing is written to disk or to the database.
     */
    public function readWorkbook(string $filePath): array
    {
        $this->authorize();

        $reader = new XlsxReader();

        try {
            if (!$reader->canRead($filePath)) {
                throw new RuntimeException('Not an Excel workbook.');
            }

            $reader->setLoadSheetsOnly(['Depreciation Setup']);
            $workbook = $reader->load($filePath);
            $sheet = $workbook->getSheet(0);
        } catch (Throwable $exception) {
            throw new RuntimeException(
                'The file could not be read. Use the downloaded .xlsx template and keep the "Depreciation Setup" sheet name.'
            );
        }

        foreach (self::HEADERS as $index => $header) {
            $value = trim((string) $sheet->getCell([$index + 1, 1])->getValue());

            if (strcasecmp($value, $header) !== 0) {
                throw new RuntimeException(
                    'The column headings were changed. Expected "'
                    . $header . '" in column ' . chr(65 + $index) . '.'
                );
            }
        }

        $highestRow = $sheet->getHighestDataRow();

        $rows = [];

        for ($row = 2; $row <= $highestRow; $row++) {
            $accumulated = $this->cellText($sheet->getCell("I{$row}"));
            $code = $this->cellText($sheet->getCell("A{$row}"));

            // Not filled in yet: leave the asset for a later upload.
            if ($accumulated === '') {
                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                throw new RuntimeException(
                    'Upload up to ' . self::MAX_ROWS . ' filled rows at a time.'
                );
            }

            $rows[] = [
                'row' => $row,
                'asset_code' => $code,
                'cost' => $this->cellText($sheet->getCell("D{$row}")),
                'life' => $this->cellText($sheet->getCell("F{$row}")),
                'salvage' => $this->cellText($sheet->getCell("G{$row}")),
                'start_date' => $this->cellDate($sheet->getCell("H{$row}")),
                'accumulated' => $accumulated,
            ];
        }

        $workbook->disconnectWorksheets();

        if ($rows === []) {
            throw new RuntimeException(
                'No filled rows were found. Enter the Accumulated Depreciation, or 0, for each asset to set up.'
            );
        }

        return $rows;
    }

    /**
     * Check every row against the current asset records.
     */
    public function validateRows(array $rows, string $asOf): array
    {
        $this->authorize();

        $asOfDate = $this->requireAsOf($asOf);

        if ($rows === [] || count($rows) > self::MAX_ROWS) {
            throw new RuntimeException('There are no valid rows to process.');
        }

        $assets = [];

        foreach ($this->loadAssets() as $asset) {
            $assets[strtoupper((string) $asset['asset_code'])] = $asset;
        }

        $seen = [];
        $results = [];

        foreach ($rows as $row) {
            $row = is_array($row) ? $row : [];
            $text = static fn(string $key): string =>
                is_scalar($row[$key] ?? null) ? trim((string) $row[$key]) : '';

            $key = strtoupper($text('asset_code'));
            $asset = $assets[$key] ?? null;
            $errors = [];
            $warnings = [];

            $cost = $this->number($text('cost'));
            $life = $this->number($text('life'));
            $salvage = $this->number($text('salvage') === '' ? '0' : $text('salvage'));
            $accumulated = $this->number($text('accumulated'));
            $startDate = $this->date($text('start_date'));

            if ($asset === null) {
                $errors[] = 'Asset Code was not found.';
            } elseif (isset($seen[$key])) {
                $errors[] = 'Asset Code appears more than once.';
            } elseif ((int) $asset['schedule_count'] > 0) {
                $errors[] = 'This asset already has a schedule.';
            } elseif ($this->isBlockedStatus($asset)) {
                $errors[] = 'Asset status is ' . $asset['status_name'] . '.';
            } elseif (
                $cost === null
                || abs($cost - (float) $asset['purchase_cost']) > 0.005
            ) {
                $errors[] = 'Purchase Cost does not match the asset record.';
            } elseif ($cost <= 0) {
                $errors[] = 'The asset has no purchase cost.';
            }

            $seen[$key] = true;

            if ($life === null || $life < 0.09 || $life > 100) {
                $errors[] = 'Useful life must be from 0.09 (1 month) to 100 years.';
            }

            if ($salvage === null || $salvage < 0) {
                $errors[] = 'Salvage value is not valid.';
            } elseif ($cost !== null && $salvage >= $cost) {
                $errors[] = 'Salvage value must be lower than the cost.';
            }

            if ($startDate === null) {
                $errors[] = 'Start date is missing or not a valid date.';
            }

            if ($accumulated === null || $accumulated < 0) {
                $errors[] = 'Accumulated depreciation is not valid.';
            } elseif (
                $cost !== null
                && $salvage !== null
                && $accumulated > round($cost - $salvage, 2)
            ) {
                $errors[] = 'Accumulated depreciation is higher than cost less salvage value.';
            } elseif (
                $accumulated > 0
                && $startDate !== null
                && $startDate > $asOfDate
            ) {
                $errors[] = 'Start date is after the "as of" date.';
            }

            $depreciable = round((float) $cost - (float) $salvage, 2);
            $monthly = 0.0;

            if ($errors === []) {
                $monthly = round(round($depreciable / $life, 2) / 12, 2);

                // Months from the start date up to the "as of" date.
                $end = $asOfDate->modify('+1 day');
                $months = $startDate > $asOfDate ? 0 :
                    ((int) $end->format('Y') - (int) $startDate->format('Y')) * 12
                    + (int) $end->format('n') - (int) $startDate->format('n')
                    - ((int) $startDate->format('j') > 1 ? 1 : 0);

                if ($monthly <= 0) {
                    $errors[] = 'The monthly depreciation is less than one centavo.';
                } elseif ($accumulated >= $depreciable) {
                    $warnings[] = 'Fully depreciated. It will be saved as Completed.';
                } elseif ($accumulated == 0.0 && $months > 0) {
                    $warnings[] = 'No recorded depreciation: about ' . $months
                        . ' past month(s) will be posted.';
                } elseif ($accumulated > 0) {
                    $expected = min($depreciable, $monthly * $months);

                    if (abs($expected - $accumulated) > $monthly * 2) {
                        $warnings[] = 'Straight line would give about '
                            . number_format($expected, 2)
                            . ' by this date. Please confirm.';
                    }
                }
            }

            $results[] = [
                'row' => (int) ($row['row'] ?? 0),
                'asset_id' => $asset !== null ? (int) $asset['id'] : 0,
                'asset_code' => $text('asset_code'),
                'asset_name' => $asset['asset_name'] ?? '',
                'cost' => $cost,
                'life' => $life,
                'salvage' => $salvage,
                'start_date' => $startDate?->format('Y-m-d') ?? $text('start_date'),
                'accumulated' => $accumulated,
                'book_value' => round((float) $cost - (float) $accumulated, 2),
                'monthly' => $monthly,
                'errors' => $errors,
                'warnings' => $warnings,
            ];
        }

        return $results;
    }

    /**
     * Create all schedules, or none if any row is no longer valid.
     */
    public function createSchedules(
        array $rows,
        string $asOf,
        int $userId
    ): int {
        $this->authorize();

        if ((int) Auth::id() !== $userId) {
            throw new RuntimeException('Invalid creating user.');
        }

        $results = $this->validateRows($rows, $asOf);

        foreach ($results as $result) {
            if ($result['errors'] !== []) {
                throw new RuntimeException(
                    'Nothing was saved. ' . $result['asset_code'] . ': '
                    . $result['errors'][0] . ' Upload the file again.'
                );
            }
        }

        $depreciation = new DepreciationService();

        $this->db->beginTransaction();

        try {
            $lock = $this->db->prepare(
                'SELECT id FROM assets WHERE id = :id FOR UPDATE'
            );

            $updateAsset = $this->db->prepare(
                'UPDATE assets
                 SET useful_life_years = :life, salvage_value = :salvage
                 WHERE id = :id'
            );

            // Lock in a fixed order so two uploads cannot deadlock.
            usort(
                $results,
                static fn(array $a, array $b): int =>
                    $a['asset_id'] <=> $b['asset_id']
            );

            foreach ($results as $result) {
                $lock->execute(['id' => $result['asset_id']]);
                $lock->fetchAll();
            }

            foreach ($results as $result) {
                $updateAsset->execute([
                    'life' => $result['life'],
                    'salvage' => $result['salvage'],
                    'id' => $result['asset_id'],
                ]);

                $depreciation->createSchedule(
                    $result['asset_id'],
                    $userId,
                    $result['start_date'],
                    (float) $result['accumulated'],
                    $result['accumulated'] > 0 ? $asOf : null
                );
            }

            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }

        return count($results);
    }

    private function authorize(): void
    {
        if (!$this->authorization->canAccessAssetMaterialAreas()) {
            throw new RuntimeException(
                'Only Asset Managers can set up depreciation.'
            );
        }
    }

    private function loadAssets(): array
    {
        return $this->db->query(
            'SELECT a.id, a.asset_code, a.asset_name, a.finance_ffe_number,
                    a.purchase_cost, a.purchase_date, a.useful_life_years,
                    a.salvage_value, s.name AS status_name,
                    (SELECT COUNT(*) FROM depreciation_schedules ds
                     WHERE ds.asset_id = a.id) AS schedule_count
             FROM assets a
             INNER JOIN asset_statuses s ON s.id = a.status_id
             ORDER BY a.asset_code'
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    private function isBlockedStatus(array $asset): bool
    {
        return in_array(
            strtolower(trim((string) $asset['status_name'])),
            self::BLOCKED_STATUSES,
            true
        );
    }

    private function requireAsOf(string $asOf): DateTimeImmutable
    {
        $date = $this->date($asOf);

        if (
            $date === null
            || $date->format('Y-m-d') !== $date->format('Y-m-t')
            || $date > new DateTimeImmutable('last day of this month')
        ) {
            throw new RuntimeException(
                'The "as of" date must be the last day of a month, not later than this month.'
            );
        }

        return $date;
    }

    private function cellText(Cell $cell): string
    {
        // Use the result saved by Excel; formulas are never run here.
        $value = $cell->isFormula()
            ? $cell->getOldCalculatedValue()
            : $cell->getValue();

        if ($value === null || $value === '') {
            // A formula without a saved result must not look like a blank cell.
            return $cell->isFormula() ? '(formula without a result)' : '';
        }

        return trim((string) $value);
    }

    private function cellDate(Cell $cell): string
    {
        $value = $this->cellText($cell);

        if ($value !== '' && is_numeric($value)) {
            $serial = (float) $value;

            return $serial >= 1 && $serial < 80000
                ? ExcelDate::excelToDateTimeObject($serial)->format('Y-m-d')
                : $value;
        }

        return $value;
    }

    private function number(string $value): ?float
    {
        $clean = str_replace([',', '₱', ' '], '', $value);

        return preg_match('/^-?\d{1,13}(\.\d+)?$/', $clean) === 1
            ? round((float) $clean, 2)
            : null;
    }

    private function date(string $value): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value
            ? $date
            : null;
    }
}