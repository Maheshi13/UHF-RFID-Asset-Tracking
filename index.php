
<?php
require_once __DIR__ . '/firestore.php';

date_default_timezone_set('Asia/Colombo');

// Initialize dashboard values
$totalAssets = 0;
$activeRFID = 0;
$detectedAssets = 0;
$inactiveAssets = 0;
$recentActivities = [];

try {

    // ---------------------------------
    // 1. Load Assets from Firestore
    // ---------------------------------

    $assets = [];

    $assetDocuments = $firestore->collection('assets')->documents();

    foreach ($assetDocuments as $document) {

        if ($document->exists()) {

            $asset = $document->data();

            $assets[$document->id()] = $asset;
        }
    }

    // Total Assets
    $totalAssets = count($assets);

    // Inactive Assets
    foreach ($assets as $asset) {

        if (($asset['status'] ?? '') === 'Inactive') {
            $inactiveAssets++;
        }
    }

    // ---------------------------------
    // 2. Load RFID Cards
    // ---------------------------------

    $rfidCards = [];

    $cardDocuments = $firestore->collection('rfid_cards')->documents();

    foreach ($cardDocuments as $document) {

        if ($document->exists()) {

            $card = $document->data();

            $rfidCards[$document->id()] = $card;

            // Count Active RFID Tags
            if (($card['status'] ?? '') === 'Active') {
                $activeRFID++;
            }
        }
    }

    // ---------------------------------
    // 3. Load Tracking Logs
    // ---------------------------------

    $logDocuments = $firestore->collection('tracking_logs')->documents();

    // Get today's date in Sri Lanka
    $today = date('Y-m-d');

    // Store unique assets detected today
    $todayDetectedAssets = [];

    $allActivities = [];

    foreach ($logDocuments as $document) {

        if (!$document->exists()) {
            continue;
        }

        $log = $document->data();

        $rfidCardId = $log['rfid_card_id'] ?? '';

        $card = $rfidCards[$rfidCardId] ?? [];

        // Ignore logs without matching RFID cards
        if (empty($card)) {
            continue;
        }

        // Find assigned asset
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

        // ---------------------------------
        // Count Unique Assets Detected Today
        // ---------------------------------

        if (
            $detectedDate !== null &&
            $detectedDate->format('Y-m-d') === $today &&
            !empty($assetId)
        ) {
            $todayDetectedAssets[$assetId] = true;
        }

        // ---------------------------------
        // Prepare Recent Activity
        // ---------------------------------

        $allActivities[] = [
            'tag_uid' => $card['tag_uid'] ?? 'Unknown',
            'asset_code' => $asset['asset_code'] ?? 'Unassigned',
            'asset_name' => $asset['asset_name'] ?? 'Unassigned',
            'location' => $asset['location'] ?? 'Not available',
            'antenna' => $log['antenna'] ?? 'Unknown',
            'detected_at' => $detectedAtText,
            'timestamp' => $detectedDate
                ? $detectedDate->getTimestamp()
                : 0
        ];
    }

    // Total unique assets detected today
    $detectedAssets = count($todayDetectedAssets);

    // ---------------------------------
    // 4. Sort Recent Activities
    // ---------------------------------

    usort($allActivities, function ($a, $b) {
        return $b['timestamp'] <=> $a['timestamp'];
    });

    // Get latest 5 activities
    $recentActivities = array_slice($allActivities, 0, 5);

} catch (Throwable $e) {

    die('Dashboard error: ' . htmlspecialchars($e->getMessage()));
}

include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';
?>


<div class="main-content">

    <!-- Page Heading -->
    <div class="page-heading">
        <h2>Dashboard</h2>
        <p>Welcome to SLT UHF RFID Asset Tracking System</p>
    </div>

    <!-- Dashboard Statistics -->
    <div class="row g-4">

        <!-- Total Assets -->
        <div class="col-xl-3 col-md-6">
            <div class="stat-card">
                <div class="stat-card-content">
                    <div>
                        <h6>Total Assets</h6>
                        <h2><?php echo $totalAssets; ?></h2>
                    </div>
                    <div class="stat-icon icon-blue">
                        <i class="bi bi-box-seam"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Active RFID Tags -->
        <div class="col-xl-3 col-md-6">
            <div class="stat-card">
                <div class="stat-card-content">
                    <div>
                        <h6>Active RFID Tags</h6>
                        <h2><?php echo $activeRFID; ?></h2>
                    </div>
                    <div class="stat-icon icon-green">
                        <i class="bi bi-credit-card-2-front"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Detected Assets -->
        <div class="col-xl-3 col-md-6">
            <div class="stat-card">
                <div class="stat-card-content">
                    <div>
                        <h6>Detected Assets Today</h6>
                        <h2><?php echo $detectedAssets; ?></h2>
                    </div>
                    <div class="stat-icon icon-purple">
                        <i class="bi bi-broadcast"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Inactive Assets -->
        <div class="col-xl-3 col-md-6">
            <div class="stat-card">
                <div class="stat-card-content">
                    <div>
                        <h6>Inactive Assets</h6>
                        <h2><?php echo $inactiveAssets; ?></h2>
                    </div>
                    <div class="stat-icon icon-orange">
                        <i class="bi bi-exclamation-circle"></i>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- Recent Tracking Activities -->
    <div class="content-panel mt-4">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">

            <h5 class="panel-heading mb-0">
                <i class="bi bi-clock-history me-2"></i>
                Recent RFID Tracking Activities
            </h5>


        </div>

        <div class="table-responsive">

            <table class="table table-hover">

                <thead>
                    <tr>
                        <th>RFID UID</th>
                        <th>Asset Code</th>
                        <th>Asset Name</th>
                        <th>Location</th>
                        <th>Antenna</th>
                        <th>Detected Date & Time</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (count($recentActivities) > 0): ?>

                        <?php foreach ($recentActivities as $activity): ?>

                            <tr>

                                <td>
                                    <strong>
                                        <?php echo htmlspecialchars($activity['tag_uid']); ?>
                                    </strong>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($activity['asset_code']); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($activity['asset_name']); ?>
                                </td>

                                <td>
                                    <i class="bi bi-geo-alt me-1 text-secondary"></i>
                                    <?php echo htmlspecialchars($activity['location']); ?>
                                </td>

                                <td>
                                    <span class="badge text-bg-primary">
                                        <?php echo htmlspecialchars($activity['antenna']); ?>
                                    </span>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($activity['detected_at']); ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="6" class="text-center py-4 text-secondary">
                                <i class="bi bi-inbox fs-3 d-block mb-2"></i>
                                No tracking activities available.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

    <!-- Quick Actions -->
    <div class="row g-3 mt-2">

        <div class="col-md-6">
            <a href="pages/live_tracking.php" class="btn btn-primary w-100">
                <i class="bi bi-broadcast me-2"></i>
                 Live Tracking
            </a>
        </div>

        <div class="col-md-6">
            <a href="pages/reports.php" class="btn btn-success w-100">
                <i class="bi bi-file-earmark-bar-graph me-2"></i>
                 Reports
            </a>
        </div>

    </div>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
