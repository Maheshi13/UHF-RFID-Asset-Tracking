
<?php

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../firestore.php';

date_default_timezone_set('Asia/Colombo');

// Convert Firestore timestamp to PHP DateTime
function convertReportDateTime($value)
{
    if ($value instanceof DateTimeInterface) {
        $date = DateTime::createFromInterface($value);
    } elseif (is_object($value) && method_exists($value, 'get')) {
        $date = $value->get();
    } elseif (is_object($value) && method_exists($value, 'toDateTime')) {
        $date = $value->toDateTime();
    } else {
        return null;
    }

    if ($date instanceof DateTimeInterface) {
        $date = DateTime::createFromInterface($date);
        return $date->setTimezone(new DateTimeZone('Asia/Colombo'));
    }

    return null;
}

// Selected report
$report = $_GET['report'] ?? 'assets';

if (!in_array($report, ['assets', 'rfid', 'tracking'], true)) {
    $report = 'assets';
}

// Date filters
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';

$columns = [];
$reportData = [];

try {

    // Load Assets
    $assets = [];

    $assetDocuments = $firestore->collection('assets')->documents();

    foreach ($assetDocuments as $document) {
        if ($document->exists()) {
            $asset = $document->data();
            $asset['id'] = $document->id();

            $assets[$document->id()] = $asset;
        }
    }

    // Load RFID Cards
    $rfidCards = [];

    $rfidDocuments = $firestore->collection('rfid_cards')->documents();

    foreach ($rfidDocuments as $document) {
        if ($document->exists()) {
            $card = $document->data();
            $card['id'] = $document->id();

            $rfidCards[$document->id()] = $card;
        }
    }

    // Load Tracking Logs
    $trackingLogs = [];

    $trackingDocuments = $firestore->collection('tracking_logs')->documents();

    foreach ($trackingDocuments as $document) {
        if ($document->exists()) {
            $log = $document->data();
            $log['id'] = $document->id();

            $trackingLogs[$document->id()] = $log;
        }
    }

    // Summary Information
    $totalAssets = count($assets);
    $activeAssets = 0;

    foreach ($assets as $asset) {
        if (($asset['status'] ?? '') === 'Active') {
            $activeAssets++;
        }
    }

    $totalRFID = count($rfidCards);
    $activeRFID = 0;

    foreach ($rfidCards as $card) {
        if (($card['status'] ?? '') === 'Active') {
            $activeRFID++;
        }
    }

    $totalDetections = count($trackingLogs);

    // Asset Report
    if ($report === 'assets') {

        $columns = [
            'Asset Code',
            'Asset Name',
            'Category',
            'Location',
            'Status'
        ];

        $assetList = array_values($assets);

        usort($assetList, function ($a, $b) {
            $dateA = convertReportDateTime($a['created_at'] ?? null);
            $dateB = convertReportDateTime($b['created_at'] ?? null);

            return ($dateB?->getTimestamp() ?? 0)
                <=> ($dateA?->getTimestamp() ?? 0);
        });

        foreach ($assetList as $asset) {
            $reportData[] = [
                'asset_code' => $asset['asset_code'] ?? '',
                'asset_name' => $asset['asset_name'] ?? '',
                'category' => $asset['category'] ?? '',
                'location' => $asset['location'] ?? '',
                'status' => $asset['status'] ?? ''
            ];
        }

    // RFID Report
    } elseif ($report === 'rfid') {

        $columns = [
            'RFID UID',
            'Asset Code',
            'Asset Name',
            'RFID Status'
        ];

        $cardList = array_values($rfidCards);

        usort($cardList, function ($a, $b) {
            $dateA = convertReportDateTime($a['created_at'] ?? null);
            $dateB = convertReportDateTime($b['created_at'] ?? null);

            return ($dateB?->getTimestamp() ?? 0)
                <=> ($dateA?->getTimestamp() ?? 0);
        });

        foreach ($cardList as $card) {

            $assetId = $card['asset_id'] ?? null;

            $asset = ($assetId !== null && $assetId !== '')
                ? ($assets[$assetId] ?? [])
                : [];

            $reportData[] = [
                'tag_uid' => $card['tag_uid'] ?? '',
                'asset_code' => $asset['asset_code'] ?? 'Unassigned',
                'asset_name' => $asset['asset_name'] ?? 'Unassigned',
                'status' => $card['status'] ?? ''
            ];
        }

    // Tracking Report
    } else {

        $columns = [
            'RFID UID',
            'Asset Code',
            'Asset Name',
            'Asset Location',
            'Antenna',
            'Antenna Location',
            'Direction',
            'Distance Between Antennas',
            'Detection Date & Time'
        ];

        foreach ($trackingLogs as $log) {

            $rfidCardId = $log['rfid_card_id'] ?? '';

            $card = $rfidCards[$rfidCardId] ?? [];

            if (empty($card)) {
                continue;
            }

            $assetId = $card['asset_id'] ?? null;

            $asset = ($assetId !== null && $assetId !== '')
                ? ($assets[$assetId] ?? [])
                : [];

            $detectedDate = convertReportDateTime(
                $log['detected_at'] ?? null
            );

            if ($dateFrom !== '') {
                if (!$detectedDate || $detectedDate->format('Y-m-d') < $dateFrom) {
                    continue;
                }
            }

            if ($dateTo !== '') {
                if (!$detectedDate || $detectedDate->format('Y-m-d') > $dateTo) {
                    continue;
                }
            }

            $distance = $log['distance_from_other_antenna'] ?? null;

            $distanceText = ($distance !== null && $distance !== '')
                ? (string) $distance . ' m (approx.)'
                : 'Not recorded';

            $reportData[] = [
                'tag_uid' => $card['tag_uid'] ?? 'Unknown',
                'asset_code' => $asset['asset_code'] ?? 'Unassigned',
                'asset_name' => $asset['asset_name'] ?? 'Unassigned',
                'location' => $asset['location'] ?? 'Not available',
                'antenna' => $log['antenna_name'] ?? $log['antenna'] ?? 'Unknown',
                'antenna_location' => $log['antenna_location'] ?? 'Not recorded',
                'antenna_direction' => $log['antenna_direction'] ?? 'Not recorded',
                'distance' => $distanceText,
                'detected_at' => $detectedDate
                    ? $detectedDate->format('Y-m-d H:i:s')
                    : 'Not available',
                '_timestamp' => $detectedDate
                    ? $detectedDate->getTimestamp()
                    : 0
            ];
        }

        // Newest first
        usort($reportData, function ($a, $b) {
            return $b['_timestamp'] <=> $a['_timestamp'];
        });

        foreach ($reportData as &$row) {
            unset($row['_timestamp']);
        }
        unset($row);
    }

} catch (Throwable $e) {
    die('Error loading reports: ' . htmlspecialchars($e->getMessage()));
}


// EXCEL EXPORT
if (isset($_GET['export']) && $_GET['export'] === 'excel') {

    try {

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $reportTitle = [
            'assets' => 'ASSET REPORT',
            'rfid' => 'RFID CARD REPORT',
            'tracking' => 'TRACKING REPORT'
        ][$report];

        $columnCount = count($columns);

        $lastColumn = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(
            $columnCount
        );

        $spreadsheet->getProperties()
            ->setCreator('SLT UHF RFID Asset Tracking System')
            ->setTitle($reportTitle)
            ->setSubject('System Report')
            ->setDescription('Generated from Firebase Firestore');

        // Main heading
        $sheet->mergeCells('A1:' . $lastColumn . '1');
        $sheet->setCellValue('A1', 'SLT UHF RFID ASSET TRACKING SYSTEM');

        $sheet->getStyle('A1:' . $lastColumn . '1')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 18,
                'color' => ['rgb' => 'FFFFFF']
            ],
            'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => '17365D']
            ],
            'alignment' => [
                'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER
            ]
        ]);

        $sheet->getRowDimension(1)->setRowHeight(35);

        // Report title
        $sheet->mergeCells('A2:' . $lastColumn . '2');
        $sheet->setCellValue('A2', $reportTitle);

        $sheet->getStyle('A2:' . $lastColumn . '2')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 14,
                'color' => ['rgb' => '17365D']
            ],
            'alignment' => [
                'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER
            ]
        ]);

        $sheet->getRowDimension(2)->setRowHeight(25);

        // Generated information
        $sheet->mergeCells('A4:' . $lastColumn . '4');

        $generatedText = 'Generated on: ' . date('d M Y, h:i A')
            . '     |     Total Records: ' . count($reportData);

        if ($report === 'tracking' && ($dateFrom !== '' || $dateTo !== '')) {
            $generatedText .= '     |     Date Range: '
                . ($dateFrom !== '' ? $dateFrom : 'All')
                . ' to '
                . ($dateTo !== '' ? $dateTo : 'All');
        }

        $sheet->setCellValue('A4', $generatedText);

        $sheet->getStyle('A4:' . $lastColumn . '4')->applyFromArray([
            'font' => [
                'italic' => true,
                'size' => 10,
                'color' => ['rgb' => '666666']
            ]
        ]);

        // Column headings
        $headerRow = 6;
        $dataStartRow = 7;

        foreach ($columns as $index => $column) {
            $columnLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(
                $index + 1
            );

            $sheet->setCellValue($columnLetter . $headerRow, $column);
        }

        $sheet->getStyle('A' . $headerRow . ':' . $lastColumn . $headerRow)
            ->applyFromArray([
                'font' => [
                    'bold' => true,
                    'color' => ['rgb' => 'FFFFFF'],
                    'size' => 11
                ],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '4472C4']
                ],
                'alignment' => [
                    'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                    'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
                    'wrapText' => true
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                        'color' => ['rgb' => 'D9E2F3']
                    ]
                ]
            ]);

        $sheet->getRowDimension($headerRow)->setRowHeight(28);

        // Report data
        $currentRow = $dataStartRow;

        foreach ($reportData as $index => $row) {

            foreach (array_values($row) as $columnIndex => $value) {

                $columnLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(
                    $columnIndex + 1
                );

                $sheet->setCellValueExplicit(
                    $columnLetter . $currentRow,
                    (string) ($value ?? ''),
                    \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
                );
            }

            if ($index % 2 === 1) {
                $sheet->getStyle('A' . $currentRow . ':' . $lastColumn . $currentRow)
                    ->getFill()
                    ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID);

                $sheet->getStyle('A' . $currentRow . ':' . $lastColumn . $currentRow)
                    ->getFill()
                    ->getStartColor()
                    ->setRGB('EAF2F8');
            }

            $currentRow++;
        }

        $lastDataRow = max($headerRow, $currentRow - 1);

        $sheet->getStyle('A' . $headerRow . ':' . $lastColumn . $lastDataRow)
            ->getBorders()
            ->getAllBorders()
            ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);

        for ($i = 1; $i <= $columnCount; $i++) {
            $columnLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i);
            $sheet->getColumnDimension($columnLetter)->setAutoSize(true);
        }

        $widthLimits = [
            'A' => 22,
            'B' => 28,
            'C' => 22,
            'D' => 25,
            'E' => 24,
            'F' => 25,
            'G' => 25,
            'H' => 28,
            'I' => 24
        ];

        foreach ($widthLimits as $letter => $width) {
            if (ord($letter) - 64 <= $columnCount) {
                $sheet->getColumnDimension($letter)->setWidth($width);
            }
        }

        // Status formatting
        if ($report === 'assets' || $report === 'rfid') {

            $statusColumn = $report === 'assets' ? 'E' : 'D';

            for ($rowNumber = $dataStartRow; $rowNumber <= $lastDataRow; $rowNumber++) {

                $status = $sheet->getCell($statusColumn . $rowNumber)->getValue();

                if ($status === 'Active') {
                    $sheet->getStyle($statusColumn . $rowNumber)
                        ->getFont()->getColor()->setRGB('008000');
                } elseif ($status === 'Inactive') {
                    $sheet->getStyle($statusColumn . $rowNumber)
                        ->getFont()->getColor()->setRGB('C00000');
                } elseif ($status === 'Under Maintenance') {
                    $sheet->getStyle($statusColumn . $rowNumber)
                        ->getFont()->getColor()->setRGB('C65911');
                }
            }
        }

        if (count($reportData) > 0) {
            $sheet->setAutoFilter(
                'A' . $headerRow . ':' . $lastColumn . $lastDataRow
            );
        }

        $sheet->freezePane('A7');

        // Print settings
        $sheet->getPageSetup()->setOrientation(
            \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE
        );

        $sheet->getPageSetup()->setPaperSize(
            \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4
        );

        $sheet->getPageSetup()->setFitToWidth(1);
        $sheet->getPageSetup()->setFitToHeight(0);
        $sheet->getPageSetup()->setFitToPage(true);

        $sheet->getPageMargins()->setTop(0.5);
        $sheet->getPageMargins()->setBottom(0.5);
        $sheet->getPageMargins()->setLeft(0.3);
        $sheet->getPageMargins()->setRight(0.3);

        // Download
        $filename = $report . '_report_' . date('Y-m-d') . '.xlsx';

        if (ob_get_length()) {
            ob_end_clean();
        }

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');

        $spreadsheet->disconnectWorksheets();

        exit;

    } catch (Throwable $e) {
        die('Excel export error: ' . htmlspecialchars($e->getMessage()));
    }
}


// PAGE DISPLAY
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';

?>





<style>
    /* Consistent summary-card layout for Reports and Tracking History */
    .summary-stat-grid {
        display: grid;
        width: 100%;
        gap: 16px;
        align-items: stretch;
    }

    .summary-stat-grid-five {
        grid-template-columns: repeat(5, minmax(0, 1fr));
    }

    .summary-stat-grid-three {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .summary-stat-item {
        min-width: 0;
    }

    .summary-stat-grid .stat-card-content {
        display: flex !important;
        align-items: center !important;
        justify-content: space-between !important;
        gap: 12px;
        width: 100%;
        min-height: 104px;
        height: 100%;
        box-sizing: border-box;
        padding: 18px 20px;
        background: #ffffff;
        border: 1px solid #e7ebf2;
        border-radius: 10px;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
    }

    .summary-stat-grid .summary-stat-info {
        flex: 1 1 auto;
        min-width: 0;
    }

    .summary-stat-grid .summary-stat-info p {
        margin: 0 0 5px !important;
        font-size: 13px;
        line-height: 1.4;
        white-space: normal;
    }

    .summary-stat-grid .summary-stat-info h3 {
        font-size: 24px;
        font-weight: 700;
        line-height: 1.2;
        color: #263445;
    }

    .summary-stat-grid .stat-icon {
        position: static !important;
        inset: auto !important;
        float: none !important;
        flex: 0 0 44px;
        width: 44px;
        height: 44px;
        min-width: 44px;
        margin: 0 !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        border-radius: 9px;
        font-size: 19px;
    }

    @media (max-width: 1199.98px) {
        .summary-stat-grid-five {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }

    @media (max-width: 767.98px) {
        .summary-stat-grid-five,
        .summary-stat-grid-three {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 479.98px) {
        .summary-stat-grid-five,
        .summary-stat-grid-three {
            grid-template-columns: 1fr;
        }
    }
</style>

<div class="main-content">

    <!-- Page Heading -->
    <div class="page-heading mb-4">
        <div>
            <h2>Reports</h2>
            <p class="text-muted mb-0">
                Generate and download asset tracking reports.
            </p>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="summary-stat-grid summary-stat-grid-five mb-4">

        <div class="summary-stat-item">
            <div class="stat-card-content">
                <div class="summary-stat-info">
                    <p class="text-muted mb-1">Total Assets</p>
                    <h3 class="mb-0"><?php echo $totalAssets; ?></h3>
                </div>
                <div class="stat-icon icon-blue">
                    <i class="bi bi-box-seam"></i>
                </div>
            </div>
        </div>

        <div class="summary-stat-item">
            <div class="stat-card-content">
                <div class="summary-stat-info">
                    <p class="text-muted mb-1">Active Assets</p>
                    <h3 class="mb-0"><?php echo $activeAssets; ?></h3>
                </div>
                <div class="stat-icon icon-green">
                    <i class="bi bi-check-circle"></i>
                </div>
            </div>
        </div>

        <div class="summary-stat-item">
            <div class="stat-card-content">
                <div class="summary-stat-info">
                    <p class="text-muted mb-1">Total RFID Cards</p>
                    <h3 class="mb-0"><?php echo $totalRFID; ?></h3>
                </div>
                <div class="stat-icon icon-gray">
                    <i class="bi bi-credit-card"></i>
                </div>
            </div>
        </div>

        <div class="summary-stat-item">
            <div class="stat-card-content">
                <div class="summary-stat-info">
                    <p class="text-muted mb-1">Active RFID Cards</p>
                    <h3 class="mb-0"><?php echo $activeRFID; ?></h3>
                </div>
                <div class="stat-icon icon-green">
                    <i class="bi bi-broadcast"></i>
                </div>
            </div>
        </div>

        <div class="summary-stat-item">
            <div class="stat-card-content">
                <div class="summary-stat-info">
                    <p class="text-muted mb-1">Total Detections</p>
                    <h3 class="mb-0"><?php echo $totalDetections; ?></h3>
                </div>
                <div class="stat-icon icon-blue">
                    <i class="bi bi-activity"></i>
                </div>
            </div>
        </div>

    </div>

    <!-- Report Selection -->
    <div class="content-panel mb-4">

        <div class="panel-heading">
            <div>
                <h5 class="mb-1">Generate Reports</h5>
                <p class="text-muted mb-0">
                    Select a report type and download it as an Excel file.
                </p>
            </div>

            <i class="bi bi-file-earmark-bar-graph fs-4 text-primary"></i>
        </div>

        <div class="p-3">

            <form method="GET" action="reports.php">

                <div class="row g-3">

                    <div class="col-md-4">
                        <label class="form-label">Select Report</label>

                        <select name="report" class="form-select"
                                onchange="this.form.submit()">

                            <option value="assets"
                                <?php echo $report === 'assets' ? 'selected' : ''; ?>>
                                Asset Report
                            </option>

                            <option value="rfid"
                                <?php echo $report === 'rfid' ? 'selected' : ''; ?>>
                                RFID Card Report
                            </option>

                            <option value="tracking"
                                <?php echo $report === 'tracking' ? 'selected' : ''; ?>>
                                Tracking Report
                            </option>

                        </select>
                    </div>

                    <?php if ($report === 'tracking'): ?>

                        <div class="col-md-4">
                            <label class="form-label">Date From</label>
                            <input
                                type="date"
                                name="date_from"
                                class="form-control"
                                value="<?php echo htmlspecialchars($dateFrom); ?>"
                            >
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Date To</label>
                            <input
                                type="date"
                                name="date_to"
                                class="form-control"
                                value="<?php echo htmlspecialchars($dateTo); ?>"
                            >
                        </div>

                    <?php endif; ?>

                </div>

                <?php if ($report === 'tracking'): ?>

                    <button type="submit" class="btn btn-primary mt-3">
                        <i class="bi bi-funnel me-1"></i>
                        Apply Date Filter
                    </button>

                <?php endif; ?>

            </form>

            <div class="mt-3">

                <a
                    href="reports.php?report=<?php echo urlencode($report); ?>&export=excel&date_from=<?php echo urlencode($dateFrom); ?>&date_to=<?php echo urlencode($dateTo); ?>"
                    class="btn btn-success"
                >
                    <i class="bi bi-file-earmark-excel me-1"></i>
                    Download Excel
                </a>

            </div>

        </div>
    </div>

    <!-- Report Table -->
    <div class="content-panel">

        <div class="panel-heading">
            <div>
                <h5 class="mb-1">
                    <?php
                    if ($report === 'assets') {
                        echo 'Asset Report';
                    } elseif ($report === 'rfid') {
                        echo 'RFID Card Report';
                    } else {
                        echo 'Tracking Report';
                    }
                    ?>
                </h5>

                <p class="text-muted mb-0">
                    Report records retrieved from Firebase Firestore.
                </p>
            </div>

            <span class="badge bg-primary">
                <?php echo count($reportData); ?> Records
            </span>
        </div>

        <div class="p-3">

            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead class="table-light">
                        <tr>
                            <th>#</th>

                            <?php foreach ($columns as $column): ?>
                                <th><?php echo htmlspecialchars($column); ?></th>
                            <?php endforeach; ?>

                        </tr>
                    </thead>

                    <tbody>

                        <?php if (!empty($reportData)): ?>

                            <?php foreach ($reportData as $index => $row): ?>

                                <tr>

                                    <td><?php echo $index + 1; ?></td>

                                    <?php foreach ($row as $key => $value): ?>

                                        <td>

                                            <?php if ($key === 'status'): ?>

                                                <?php if ($value === 'Active'): ?>

                                                    <span class="badge bg-success-subtle text-success">
                                                        Active
                                                    </span>

                                                <?php elseif ($value === 'Inactive'): ?>

                                                    <span class="badge bg-danger-subtle text-danger">
                                                        Inactive
                                                    </span>

                                                <?php elseif ($value === 'Under Maintenance'): ?>

                                                    <span class="badge bg-warning-subtle text-warning-emphasis">
                                                        Under Maintenance
                                                    </span>

                                                <?php else: ?>

                                                    <span class="badge bg-secondary">
                                                        <?php echo htmlspecialchars((string) $value); ?>
                                                    </span>

                                                <?php endif; ?>

                                            <?php elseif ($key === 'antenna'): ?>

                                                <span class="badge <?php echo $value === 'Antenna 1' ? 'bg-success-subtle text-success' : ($value === 'Antenna 2' ? 'bg-primary-subtle text-primary' : 'bg-secondary'); ?>">
                                                    <?php echo htmlspecialchars((string) $value); ?>
                                                </span>

                                            <?php else: ?>

                                                <?php
                                                echo htmlspecialchars(
                                                    $value === null || $value === ''
                                                        ? 'Not assigned'
                                                        : (string) $value
                                                );
                                                ?>

                                            <?php endif; ?>

                                        </td>

                                    <?php endforeach; ?>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="<?php echo count($columns) + 1; ?>"
                                    class="text-center py-5">

                                    <i class="bi bi-inbox fs-1 text-muted"></i>

                                    <h6 class="mt-2">No Records Available</h6>

                                    <p class="text-muted mb-0">
                                        There are no records for this report.
                                    </p>

                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>
    </div>

</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
