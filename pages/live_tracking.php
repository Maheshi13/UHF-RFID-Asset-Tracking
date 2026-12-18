
<?php

require_once __DIR__ . '/../firestore.php';

$successMessage = "";
$errorMessage = "";

$availableCards = [];
$trackingLogs = [];
$antennas = [];

$todayCount = 0;
$totalDetections = 0;

$timezone = new DateTimeZone('Asia/Colombo');

// Get today's date using Sri Lanka timezone
$today = new DateTime('today', $timezone);
$tomorrow = (clone $today)->modify('+1 day');

try {

    // ---------------------------------------
    // 1. Get antennas from Firestore
    // ---------------------------------------

    $antennaDocuments = $firestore->collection('antennas')->documents();

    foreach ($antennaDocuments as $document) {

        if (!$document->exists()) {
            continue;
        }

        $antennaData = $document->data();

        $antennaData['id'] = $document->id();

        // Only include active antennas
        if (($antennaData['status'] ?? '') === 'Active') {
            $antennas[$document->id()] = $antennaData;
        }
    }

    // Sort antennas by name
    uasort($antennas, function ($a, $b) {
        return strnatcasecmp(
            $a['antenna_name'] ?? '',
            $b['antenna_name'] ?? ''
        );
    });


    // ---------------------------------------
    // 2. Get assets from Firestore
    // ---------------------------------------

    $assets = [];

    $assetDocuments = $firestore->collection('assets')->documents();

    foreach ($assetDocuments as $document) {

        if ($document->exists()) {

            $asset = $document->data();

            $assets[$document->id()] = $asset;
        }
    }


    // ---------------------------------------
    // 3. Get RFID cards
    // ---------------------------------------

    $cardDocuments = $firestore->collection('rfid_cards')->documents();

    $allCards = [];

    foreach ($cardDocuments as $document) {

        if (!$document->exists()) {
            continue;
        }

        $card = $document->data();

        $cardId = $document->id();

        $assetId = $card['asset_id'] ?? null;

        // Only include active RFID cards assigned to active assets
        if (
            ($card['status'] ?? 'Active') === 'Active' &&
            !empty($assetId) &&
            isset($assets[$assetId]) &&
            ($assets[$assetId]['status'] ?? 'Active') === 'Active'
        ) {

            $card['id'] = $cardId;

            $card['asset_code'] = $assets[$assetId]['asset_code'] ?? '';
            $card['asset_name'] = $assets[$assetId]['asset_name'] ?? '';

            $availableCards[$cardId] = $card;
        }

        $allCards[$cardId] = $card;
    }


    // Sort available RFID cards by UID
    uasort($availableCards, function ($a, $b) {
        return strnatcasecmp(
            $a['tag_uid'] ?? '',
            $b['tag_uid'] ?? ''
        );
    });


    // ---------------------------------------
    // 4. Record manual test detection
    // ---------------------------------------

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        $rfidCardId = $_POST['rfid_card_id'] ?? '';
        $antennaId = $_POST['antenna_id'] ?? '';

        $selectedAntenna = $antennas[$antennaId] ?? null;

        if (
            $rfidCardId === '' ||
            $antennaId === ''
        ) {

            $errorMessage = "Please select a valid RFID card and antenna.";

        } elseif (!isset($availableCards[$rfidCardId])) {

            $errorMessage = "This RFID card is not active or assigned to an active asset.";

        } elseif ($selectedAntenna === null) {

            $errorMessage = "The selected antenna is not available or active.";

        } else {

            $antennaName = $selectedAntenna['antenna_name'] ?? 'Unknown';

            // Save detection to Firestore
            $newLog = $firestore->collection('tracking_logs')->newDocument();

            $newLog->set([

                'rfid_card_id' => $rfidCardId,

                // Keep existing field for compatibility
                'antenna' => $antennaName,

                // Antenna information
                'antenna_id' => $antennaId,

                'antenna_name' => $antennaName,

                'antenna_location' =>
                    $selectedAntenna['location'] ?? '',

                'antenna_direction' =>
                    $selectedAntenna['direction'] ?? '',

                'distance_from_other_antenna' =>
                    $selectedAntenna['distance_from_other_antenna'] ?? '',

                'detected_at' => new DateTime()

            ]);

            $successMessage = "Test detection recorded successfully!";
        }
    }


    // ---------------------------------------
    // 5. Get tracking records
    // ---------------------------------------

    $logDocuments = $firestore->collection('tracking_logs')->documents();

    foreach ($logDocuments as $document) {

        if (!$document->exists()) {
            continue;
        }

        $log = $document->data();

        $cardId = $log['rfid_card_id'] ?? '';

        $card = $allCards[$cardId] ?? [];

        $assetId = $card['asset_id'] ?? '';

        $asset = $assets[$assetId] ?? [];


        // Convert Firestore timestamp to PHP DateTime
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

            $detectedDate = $detectedDate->setTimezone($timezone);

        } else {

            $detectedDate = null;
        }


        if ($detectedDate !== null) {

            // Count today's detections
            if (
                $detectedDate >= $today &&
                $detectedDate < $tomorrow
            ) {
                $todayCount++;
            }

            $log['detected_at'] = $detectedDate->format('Y-m-d H:i:s');

            $log['_sort_time'] = $detectedDate->getTimestamp();

        } else {

            $log['detected_at'] = 'Not available';

            $log['_sort_time'] = 0;
        }


        // Add RFID and asset details
        $log['tag_uid'] = $card['tag_uid'] ?? 'Unknown';

        $log['asset_code'] = $asset['asset_code'] ?? 'Unassigned';

        $log['asset_name'] = $asset['asset_name'] ?? 'Unassigned';

        $log['location'] = $asset['location'] ?? 'Not available';

        // Use saved antenna name, with fallback for older records
        $log['antenna'] = $log['antenna_name']
            ?? $log['antenna']
            ?? 'Unknown';

        $trackingLogs[] = $log;
    }


    // ---------------------------------------
    // 6. Sort latest detections first
    // ---------------------------------------

    usort($trackingLogs, function ($a, $b) {
        return $b['_sort_time'] <=> $a['_sort_time'];
    });

    $totalDetections = count($trackingLogs);

    // Display only the latest 100 records
    $trackingLogs = array_slice($trackingLogs, 0, 100);


} catch (Throwable $e) {

    $errorMessage = "Firestore Error: " . $e->getMessage();
}


include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';

?>


<style>
/* Live Tracking summary cards */
.live-tracking-stat-card {
    height: 100%;
    min-height: 126px;
    padding: 22px 24px;
    background: #ffffff;
    border: 1px solid #e7ebf0;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(25, 42, 70, 0.06);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
}
.live-tracking-stat-card .stat-label {
    margin: 0 0 8px;
    color: #667085;
    font-size: 14px;
    font-weight: 500;
}
.live-tracking-stat-card .stat-number {
    margin: 0;
    color: #172b4d;
    font-size: 34px;
    line-height: 1.15;
    font-weight: 750;
    letter-spacing: -0.5px;
    font-variant-numeric: tabular-nums;
}
.live-tracking-stat-card .stat-icon {
    width: 52px;
    height: 52px;
    min-width: 52px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    font-size: 23px;
}
@media (max-width: 576px) {
    .live-tracking-stat-card {
        min-height: 108px;
        padding: 18px;
    }
    .live-tracking-stat-card .stat-number {
        font-size: 30px;
    }
}
</style>

<div class="main-content">

    <!-- Page Heading -->
    <div class="page-heading mb-4">

        <div>
            <h2>Live RFID Tracking</h2>

            <p class="text-muted mb-0">
                Monitor RFID detection activities and tracking records.
            </p>
        </div>

    </div>


    <!-- Statistics -->
    <div class="row g-3 mb-4">

        <div class="col-md-4">

            <div class="live-tracking-stat-card">

                <div class="w-100 d-flex justify-content-between align-items-center">

                    <div class="stat-card-content d-flex flex-column align-items-start">
    <p class="text-muted mb-2">Today's Detections</p>
    <h3 class="mb-0 fw-bold" style="font-size: 30px; color: #172b4d;">
        <?= $todayCount ?>
    </h3>
</div>

                    <div class="stat-icon icon-blue">
                        <i class="bi bi-activity"></i>
                    </div>

                </div>

            </div>

        </div>


        <div class="col-md-4">

            <div class="live-tracking-stat-card">

                <div class="w-100 d-flex justify-content-between align-items-center">

                    <div class="stat-card-content d-flex flex-column align-items-start">
    <p class="text-muted mb-2">Active RFID Cards</p>
    <h3 class="mb-0 fw-bold" style="font-size: 30px; color: #172b4d;">
        <?= count($availableCards) ?>
    </h3>
</div>

                    <div class="stat-icon icon-green">
                        <i class="bi bi-upc-scan"></i>
                    </div>

                </div>

            </div>

        </div>


        <div class="col-md-4">

            <div class="live-tracking-stat-card">

                <div class="w-100 d-flex justify-content-between align-items-center">

                   <div class="stat-card-content d-flex flex-column align-items-start">
    <p class="text-muted mb-2">Total Detection Records</p>
    <h3 class="mb-0 fw-bold" style="font-size: 30px; color: #172b4d;">
        <?= $totalDetections ?>
    </h3>
</div>

                    <div class="stat-icon icon-gray">
                        <i class="bi bi-clock-history"></i>
                    </div>

                </div>

            </div>

        </div>

    </div>


    <!-- Success Message -->
    <?php if ($successMessage): ?>

        <div class="alert alert-success">
            <i class="bi bi-check-circle me-2"></i>
            <?= htmlspecialchars($successMessage) ?>
        </div>

    <?php endif; ?>


    <!-- Error Message -->
    <?php if ($errorMessage): ?>

        <div class="alert alert-danger">
            <i class="bi bi-exclamation-triangle me-2"></i>
            <?= htmlspecialchars($errorMessage) ?>
        </div>

    <?php endif; ?>


    <!-- Manual Test Detection -->
    <div class="content-panel mb-4">

        <div class="panel-heading">

            <div>
                <h5 class="mb-1">
                    <i class="bi bi-broadcast me-2"></i>
                    Test Detection
                </h5>

                <small class="text-muted">
                    Manually create a test RFID detection record.
                </small>
            </div>

            <span class="badge bg-warning text-dark">
                Manual Test
            </span>

        </div>


        <div class="p-4">

            <div class="alert alert-info mb-4">

                <i class="bi bi-info-circle me-2"></i>

                This form creates temporary test detection records.
                These are not actual RFID reader detections.

            </div>


            <?php if (count($availableCards) > 0 && count($antennas) > 0): ?>

                <form method="POST">

                    <div class="row g-4">

                        <!-- RFID Card -->
                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Select RFID Card
                                <span class="text-danger">*</span>
                            </label>

                            <div class="input-group">

                                <span class="input-group-text">
                                    <i class="bi bi-upc-scan"></i>
                                </span>

                                <select
                                    name="rfid_card_id"
                                    class="form-select"
                                    required
                                >

                                    <option value="">
                                        -- Select RFID Card --
                                    </option>

                                    <?php foreach ($availableCards as $card): ?>

                                        <option value="<?= htmlspecialchars($card['id']) ?>">

                                            <?= htmlspecialchars(
                                                $card['tag_uid'] . ' - ' .
                                                $card['asset_code'] . ' (' .
                                                $card['asset_name'] . ')'
                                            ) ?>

                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <small class="text-muted">
                                Only active RFID cards assigned to active assets are shown.
                            </small>

                        </div>


                        <!-- Antenna -->
                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Select Antenna
                                <span class="text-danger">*</span>
                            </label>

                            <div class="input-group">

                                <span class="input-group-text">
                                    <i class="bi bi-broadcast-pin"></i>
                                </span>

                                <select
                                    name="antenna_id"
                                    id="antennaSelect"
                                    class="form-select"
                                    required
                                >

                                    <option value="">
                                        -- Select Antenna --
                                    </option>

                                    <?php foreach ($antennas as $antenna): ?>

                                        <option
                                            value="<?= htmlspecialchars($antenna['id']) ?>"
                                            data-location="<?= htmlspecialchars($antenna['location'] ?? '', ENT_QUOTES) ?>"
                                            data-direction="<?= htmlspecialchars($antenna['direction'] ?? '', ENT_QUOTES) ?>"
                                            data-distance="<?= htmlspecialchars($antenna['distance_from_other_antenna'] ?? '', ENT_QUOTES) ?>"
                                        >

                                            <?= htmlspecialchars(
                                                $antenna['antenna_name'] ?? 'Unnamed Antenna'
                                            ) ?>

                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <small class="text-muted">
                                Select an antenna registered in Firebase Firestore.
                            </small>


                            <!-- Selected Antenna Information -->
                            <div
                                id="antennaInfo"
                                class="alert alert-light border mt-3 mb-0"
                                style="display:none;"
                            >

                                <div class="small">

                                    <div class="mb-1">
                                        <strong>Location:</strong>
                                        <span id="antennaLocation"></span>
                                    </div>

                                    <div class="mb-1">
                                        <strong>Direction:</strong>
                                        <span id="antennaDirection"></span>
                                    </div>

                                    <div>
                                        <strong>Distance from other antenna:</strong>
                                        <span id="antennaDistance"></span>
                                    </div>

                                </div>

                            </div>

                        </div>

                    </div>


                    <div class="mt-4">

                        <button type="submit" class="btn btn-primary">

                            <i class="bi bi-plus-circle me-2"></i>
                            Record Test Detection

                        </button>

                    </div>

                </form>


            <?php elseif (count($availableCards) === 0): ?>

                <div class="alert alert-warning mb-0">

                    <i class="bi bi-exclamation-circle me-2"></i>

                    No active RFID cards assigned to active assets.
                    Please register and assign an RFID card first.

                </div>


            <?php else: ?>

                <div class="alert alert-warning mb-0">

                    <i class="bi bi-exclamation-circle me-2"></i>

                    No active antennas were found in Firestore.
                    Please check the antennas collection and ensure both antenna documents have status set to Active.

                </div>

            <?php endif; ?>

        </div>

    </div>


    <!-- Recent Detection Records -->
    <div class="content-panel">

        <div class="panel-heading">

            <div>
                <h5 class="mb-1">
                    <i class="bi bi-clock-history me-2"></i>
                    Recent Detection Records
                </h5>

                <small class="text-muted">
                    Latest 100 RFID detection records.
                </small>
            </div>

            <span class="badge bg-primary">
                <?= count($trackingLogs) ?> Records
            </span>

        </div>


        <div class="table-responsive">

            <table class="table table-hover align-middle mb-0">

                <thead class="table-light">

                    <tr>

                        <th>#</th>
                        <th>RFID UID</th>
                        <th>Asset Code</th>
                        <th>Asset Name</th>
                        <th>Location</th>
                        <th>Antenna</th>
                        <th>Detected Date & Time</th>

                    </tr>

                </thead>


                <tbody>

                    <?php if (count($trackingLogs) > 0): ?>

                        <?php foreach ($trackingLogs as $index => $log): ?>

                            <tr>

                                <td>
                                    <?= $index + 1 ?>
                                </td>


                                <td>
                                    <span class="fw-semibold">
                                        <?= htmlspecialchars($log['tag_uid']) ?>
                                    </span>
                                </td>


                                <td>
                                    <?= htmlspecialchars($log['asset_code']) ?>
                                </td>


                                <td>
                                    <?= htmlspecialchars($log['asset_name']) ?>
                                </td>


                                <td>
                                    <i class="bi bi-geo-alt text-muted me-1"></i>
                                    <?= htmlspecialchars($log['location']) ?>
                                </td>


                                <td>

                                    <?php if (($log['antenna'] ?? '') === 'Antenna 1'): ?>

                                        <span class="badge bg-primary">
                                            Antenna 1
                                        </span>

                                    <?php elseif (($log['antenna'] ?? '') === 'Antenna 2'): ?>

                                        <span class="badge bg-success">
                                            Antenna 2
                                        </span>

                                    <?php else: ?>

                                        <span class="badge bg-secondary">
                                            <?= htmlspecialchars($log['antenna'] ?? 'Unknown') ?>
                                        </span>

                                    <?php endif; ?>

                                </td>


                                <td>
                                    <i class="bi bi-calendar3 text-muted me-1"></i>
                                    <?= htmlspecialchars($log['detected_at']) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>


                    <?php else: ?>

                        <tr>

                            <td colspan="7" class="text-center py-5">

                                <i class="bi bi-inbox fs-1 text-muted"></i>

                                <p class="text-muted mt-2 mb-0">
                                    No detection records available.
                                </p>

                            </td>

                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>


<!-- Antenna Information Display -->
<script>
document.addEventListener('DOMContentLoaded', function () {

    const antennaSelect = document.getElementById('antennaSelect');

    const antennaInfo = document.getElementById('antennaInfo');

    if (!antennaSelect || !antennaInfo) {
        return;
    }

    antennaSelect.addEventListener('change', function () {

        const selectedOption = this.options[this.selectedIndex];

        if (!this.value) {

            antennaInfo.style.display = 'none';

            return;
        }

        document.getElementById('antennaLocation').textContent =
            selectedOption.dataset.location || 'Not specified';

        document.getElementById('antennaDirection').textContent =
            selectedOption.dataset.direction || 'Not specified';

        document.getElementById('antennaDistance').textContent =
            selectedOption.dataset.distance || 'Not specified';

        antennaInfo.style.display = 'block';

    });

});
</script>


<?php include __DIR__ . '/../includes/footer.php'; ?>
