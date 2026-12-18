
<?php

require_once __DIR__ . '/../firestore.php';

date_default_timezone_set('Asia/Colombo');

// Get filter values
$tagUid = trim($_GET['tag_uid'] ?? '');
$assetCode = trim($_GET['asset_code'] ?? '');
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';
$antenna = $_GET['antenna'] ?? '';

$trackingLogs = [];

try {

    // Load assets
    $assets = [];

    $assetDocuments = $firestore->collection('assets')->documents();

    foreach ($assetDocuments as $document) {
        if ($document->exists()) {
            $assets[$document->id()] = $document->data();
        }
    }

    // Load RFID cards
    $cards = [];

    $cardDocuments = $firestore->collection('rfid_cards')->documents();

    foreach ($cardDocuments as $document) {
        if ($document->exists()) {
            $cards[$document->id()] = $document->data();
        }
    }

    // Load tracking logs
    $logDocuments = $firestore->collection('tracking_logs')->documents();

    foreach ($logDocuments as $document) {

        if (!$document->exists()) {
            continue;
        }

        $log = $document->data();

        $rfidCardId = $log['rfid_card_id'] ?? '';
        $card = $cards[$rfidCardId] ?? [];

        if (empty($card)) {
            continue;
        }

        $assetId = $card['asset_id'] ?? null;

        $asset = ($assetId !== null && $assetId !== '')
            ? ($assets[$assetId] ?? [])
            : [];

        // Convert Firestore timestamp
        $detectedAt = $log['detected_at'] ?? null;

        if ($detectedAt instanceof DateTimeInterface) {
            $detectedDate = DateTime::createFromInterface($detectedAt);
        } elseif (is_object($detectedAt) && method_exists($detectedAt, 'get')) {
            $detectedDate = $detectedAt->get();
        } elseif (is_object($detectedAt) && method_exists($detectedAt, 'toDateTime')) {
            $detectedDate = $detectedAt->toDateTime();
        } else {
            $detectedDate = null;
        }

        if ($detectedDate instanceof DateTimeInterface) {
            $detectedDate = DateTime::createFromInterface($detectedDate);
            $detectedDate = $detectedDate->setTimezone(
                new DateTimeZone('Asia/Colombo')
            );
        }

        $detectedAtText = $detectedDate
            ? $detectedDate->format('Y-m-d H:i:s')
            : 'Not available';

        // Get antenna information saved in the tracking log
        $antennaName = $log['antenna_name']
            ?? $log['antenna']
            ?? 'Unknown';

        $antennaLocation = $log['antenna_location'] ?? 'Not recorded';

        $antennaDirection = $log['antenna_direction'] ?? 'Not recorded';

        $distance = $log['distance_from_other_antenna'] ?? null;

        $distanceText = (
            $distance !== null &&
            $distance !== ''
        )
            ? $distance . ' m (approx.)'
            : 'Not recorded';

        $record = [
            'tag_uid' => $card['tag_uid'] ?? 'Unknown',
            'asset_code' => $asset['asset_code'] ?? 'Unassigned',
            'asset_name' => $asset['asset_name'] ?? 'Unassigned',

            // Asset's registered location
            'location' => $asset['location'] ?? 'Not available',

            // Antenna information
            'antenna' => $antennaName,
            'antenna_location' => $antennaLocation,
            'antenna_direction' => $antennaDirection,
            'distance' => $distanceText,

            'detected_at' => $detectedAtText,
            'timestamp' => $detectedDate
        ];

        // RFID UID filter
        if (
            $tagUid !== '' &&
            stripos($record['tag_uid'], $tagUid) === false
        ) {
            continue;
        }

        // Asset code filter
        if (
            $assetCode !== '' &&
            stripos($record['asset_code'], $assetCode) === false
        ) {
            continue;
        }

        // Antenna filter
        if (
            in_array($antenna, ['Antenna 1', 'Antenna 2'], true) &&
            $record['antenna'] !== $antenna
        ) {
            continue;
        }

        // Date From filter
        if ($dateFrom !== '') {
            if (!$detectedDate || $detectedDate->format('Y-m-d') < $dateFrom) {
                continue;
            }
        }

        // Date To filter
        if ($dateTo !== '') {
            if (!$detectedDate || $detectedDate->format('Y-m-d') > $dateTo) {
                continue;
            }
        }

        $trackingLogs[] = $record;
    }

    // Newest first
    usort($trackingLogs, function ($a, $b) {

        if ($a['timestamp'] === null) {
            return 1;
        }

        if ($b['timestamp'] === null) {
            return -1;
        }

        return $b['timestamp']->getTimestamp()
            <=> $a['timestamp']->getTimestamp();
    });

    // Maximum 500 records
    $trackingLogs = array_slice($trackingLogs, 0, 500);

} catch (Throwable $e) {
    die('Error loading tracking history: ' . htmlspecialchars($e->getMessage()));
}

// Statistics
$totalRecords = count($trackingLogs);

$antenna1Count = 0;
$antenna2Count = 0;

foreach ($trackingLogs as $log) {

    if ($log['antenna'] === 'Antenna 1') {
        $antenna1Count++;
    } elseif ($log['antenna'] === 'Antenna 2') {
        $antenna2Count++;
    }
}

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
            <h2>Tracking History</h2>
            <p class="text-muted mb-0">
                View and search recorded RFID detection activities.
            </p>
        </div>
    </div>

    <!-- Statistics -->
    <div class="summary-stat-grid summary-stat-grid-three mb-4">

        <div class="summary-stat-item">
            <div class="stat-card-content">
                <div class="summary-stat-info">
                    <p class="text-muted mb-1">Total Detection Records</p>
                    <h3 class="mb-0"><?php echo $totalRecords; ?></h3>
                </div>
                <div class="stat-icon icon-blue">
                    <i class="bi bi-clock-history"></i>
                </div>
            </div>
        </div>

        <div class="summary-stat-item">
            <div class="stat-card-content">
                <div class="summary-stat-info">
                    <p class="text-muted mb-1">Antenna 1 Detections</p>
                    <h3 class="mb-0"><?php echo $antenna1Count; ?></h3>
                </div>
                <div class="stat-icon icon-green">
                    <i class="bi bi-broadcast"></i>
                </div>
            </div>
        </div>

        <div class="summary-stat-item">
            <div class="stat-card-content">
                <div class="summary-stat-info">
                    <p class="text-muted mb-1">Antenna 2 Detections</p>
                    <h3 class="mb-0"><?php echo $antenna2Count; ?></h3>
                </div>
                <div class="stat-icon icon-gray">
                    <i class="bi bi-broadcast-pin"></i>
                </div>
            </div>
        </div>

    </div>

    <!-- Search and Filters -->
    <div class="content-panel mb-4">

        <div class="panel-heading">
            <div>
                <h5 class="mb-1">Search Detection Records</h5>
                <p class="text-muted mb-0">
                    Filter records using RFID, asset, date or antenna.
                </p>
            </div>
            <i class="bi bi-funnel fs-4 text-primary"></i>
        </div>

        <div class="p-3">

            <form method="GET" action="tracking_history.php">

                <div class="row g-3">

                    <div class="col-md-6">
                        <label class="form-label">RFID Tag UID</label>
                        <input
                            type="text"
                            name="tag_uid"
                            class="form-control"
                            placeholder="Enter RFID UID"
                            value="<?php echo htmlspecialchars($tagUid); ?>"
                        >
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Asset Code</label>
                        <input
                            type="text"
                            name="asset_code"
                            class="form-control"
                            placeholder="Enter Asset Code"
                            value="<?php echo htmlspecialchars($assetCode); ?>"
                        >
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Date From</label>
                        <input
                            type="date"
                            name="date_from"
                            class="form-control"
                            value="<?php echo htmlspecialchars($dateFrom); ?>"
                        >
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Date To</label>
                        <input
                            type="date"
                            name="date_to"
                            class="form-control"
                            value="<?php echo htmlspecialchars($dateTo); ?>"
                        >
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Antenna</label>

                        <select name="antenna" class="form-select">

                            <option value="">All Antennas</option>

                            <option value="Antenna 1"
                                <?php echo ($antenna === 'Antenna 1') ? 'selected' : ''; ?>>
                                Antenna 1
                            </option>

                            <option value="Antenna 2"
                                <?php echo ($antenna === 'Antenna 2') ? 'selected' : ''; ?>>
                                Antenna 2
                            </option>

                        </select>
                    </div>

                </div>

                <div class="d-flex flex-wrap gap-2 mt-4">

                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-search me-1"></i>
                        Search Records
                    </button>

                    <a href="tracking_history.php" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>
                        Clear Filters
                    </a>

                </div>

            </form>

        </div>
    </div>

    <!-- Detection History -->
    <div class="content-panel">

        <div class="panel-heading">
            <div>
                <h5 class="mb-1">Detection History</h5>
                <p class="text-muted mb-0">
                    Latest RFID detection activities.
                </p>
            </div>

            <span class="badge bg-primary">
                <?php echo $totalRecords; ?> Records
            </span>
        </div>

        <div class="p-3">

            <div class="d-flex justify-content-between align-items-center mb-3">
                <small class="text-muted">
                    Showing up to 500 records, newest first.
                </small>
            </div>

            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>RFID UID</th>
                            <th>Asset Code</th>
                            <th>Asset Name</th>
                            <th>Asset Location</th>
                            <th>Antenna</th>
                            <th>Antenna Location</th>
                            <th>Direction</th>
                            <th>Distance</th>
                            <th>Detection Date &amp; Time</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (!empty($trackingLogs)): ?>

                            <?php foreach ($trackingLogs as $index => $log): ?>

                                <tr>

                                    <td>
                                        <?php echo $index + 1; ?>
                                    </td>

                                    <td>
                                        <span class="fw-semibold">
                                            <?php echo htmlspecialchars($log['tag_uid']); ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($log['asset_code']); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($log['asset_name']); ?>
                                    </td>

                                    <td>
                                        <i class="bi bi-geo-alt text-muted me-1"></i>
                                        <?php echo htmlspecialchars($log['location']); ?>
                                    </td>

                                    <td>

                                        <?php if ($log['antenna'] === 'Antenna 1'): ?>

                                            <span class="badge bg-success-subtle text-success">
                                                <i class="bi bi-broadcast me-1"></i>
                                                Antenna 1
                                            </span>

                                        <?php elseif ($log['antenna'] === 'Antenna 2'): ?>

                                            <span class="badge bg-primary-subtle text-primary">
                                                <i class="bi bi-broadcast-pin me-1"></i>
                                                Antenna 2
                                            </span>

                                        <?php else: ?>

                                            <span class="badge bg-secondary">
                                                <?php echo htmlspecialchars($log['antenna']); ?>
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                    <td>
                                        <i class="bi bi-geo-alt text-muted me-1"></i>
                                        <?php echo htmlspecialchars($log['antenna_location']); ?>
                                    </td>

                                    <td>
                                        <i class="bi bi-arrow-left-right text-muted me-1"></i>
                                        <?php echo htmlspecialchars($log['antenna_direction']); ?>
                                    </td>

                                    <td>
                                        <i class="bi bi-rulers text-muted me-1"></i>
                                        <?php echo htmlspecialchars((string)$log['distance']); ?>
                                    </td>

                                    <td>
                                        <i class="bi bi-calendar3 text-muted me-1"></i>
                                        <?php echo htmlspecialchars($log['detected_at']); ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="10" class="text-center py-5">

                                    <i class="bi bi-inbox fs-1 text-muted"></i>

                                    <h6 class="mt-2">No Tracking Records Found</h6>

                                    <p class="text-muted mb-0">
                                        No detection records match your search criteria.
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
