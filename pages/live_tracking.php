
<?php

require_once __DIR__ . '/../firestore.php';

$errorMessage = "";

$availableCards = [];
$trackingLogs = [];
$antennas = [];

$todayCount = 0;
$totalDetections = 0;

$timezone = new DateTimeZone('Asia/Colombo');

$today = new DateTime('today', $timezone);
$tomorrow = (clone $today)->modify('+1 day');

try {

    // ---------------------------------------
    // 1. Get active antennas from Firestore
    // ---------------------------------------

    $antennaDocuments = $firestore->collection('antennas')->documents();

    foreach ($antennaDocuments as $document) {

        if (!$document->exists()) {
            continue;
        }

        $antennaData = $document->data();
        $antennaData['id'] = $document->id();

        if (($antennaData['status'] ?? '') === 'Active') {
            $antennas[$document->id()] = $antennaData;
        }
    }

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
            $assets[$document->id()] = $document->data();
        }
    }


    // ---------------------------------------
    // 3. Get RFID cards from Firestore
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


    // Sort RFID cards by UID
    uasort($availableCards, function ($a, $b) {
        return strnatcasecmp(
            $a['tag_uid'] ?? '',
            $b['tag_uid'] ?? ''
        );
    });


    // ---------------------------------------
    // 4. Automatic RFID simulation request
    // ---------------------------------------

    if (
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        ($_POST['action'] ?? '') === 'simulation_detection'
    ) {

        header('Content-Type: application/json');

        try {

            $rfidCardId = $_POST['rfid_card_id'] ?? '';
            $antennaId = $_POST['antenna_id'] ?? '';
            $simulationId = $_POST['simulation_id'] ?? '';
            $movementDirection = $_POST['movement_direction'] ?? '';
            $sequence = (int) ($_POST['sequence'] ?? 0);

            $validDirections = [
                'Antenna 1 -> Antenna 2',
                'Antenna 2 -> Antenna 1'
            ];

            // Validate RFID card
            if (!isset($availableCards[$rfidCardId])) {

                throw new Exception(
                    "The selected RFID card is not active or assigned to an active asset."
                );
            }

            // Validate antennas
            if (
                !isset($antennas['antenna_1']) ||
                !isset($antennas['antenna_2'])
            ) {

                throw new Exception(
                    "Both Antenna 1 and Antenna 2 must be active in Firestore."
                );
            }

            // Validate simulation information
            if (
                $simulationId === '' ||
                !in_array($movementDirection, $validDirections, true) ||
                !in_array($sequence, [1, 2], true)
            ) {

                throw new Exception("Invalid simulation information.");
            }

            // Determine expected antenna
            if ($movementDirection === 'Antenna 1 -> Antenna 2') {

                $expectedAntennaId = ($sequence === 1)
                    ? 'antenna_1'
                    : 'antenna_2';

            } else {

                $expectedAntennaId = ($sequence === 1)
                    ? 'antenna_2'
                    : 'antenna_1';
            }

            if ($antennaId !== $expectedAntennaId) {

                throw new Exception(
                    "The antenna sequence does not match the movement direction."
                );
            }

            $selectedAntenna = $antennas[$antennaId];

            $antennaName = $selectedAntenna['antenna_name'] ?? 'Unknown';


            // Save simulated detection to Firestore
            $newLog = $firestore
                ->collection('tracking_logs')
                ->newDocument();

            $newLog->set([

                'rfid_card_id' => $rfidCardId,

                'antenna' => $antennaName,

                'antenna_id' => $antennaId,

                'antenna_name' => $antennaName,

                'antenna_location' =>
                    $selectedAntenna['location'] ?? '',

                'antenna_direction' =>
                    $selectedAntenna['direction'] ?? '',

                'distance_from_other_antenna' =>
                    $selectedAntenna['distance_from_other_antenna'] ?? '',

                'detected_at' => new DateTime('now', $timezone),

                'detection_type' => 'Simulation',

                'simulation_id' => $simulationId,

                'movement_direction' => $movementDirection,

                'detection_sequence' => $sequence

            ]);

            echo json_encode([
                'success' => true,
                'message' => $antennaName . ' detection recorded successfully.'
            ]);

            exit;

        } catch (Throwable $e) {

            http_response_code(400);

            echo json_encode([
                'success' => false,
                'message' => $e->getMessage()
            ]);

            exit;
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

        $log['antenna'] = $log['antenna_name']
            ?? $log['antenna']
            ?? 'Unknown';

        $log['detection_type'] = $log['detection_type']
            ?? 'Manual Test';

        $log['movement_direction'] = $log['movement_direction']
            ?? 'Not available';

        $trackingLogs[] = $log;
    }


    // ---------------------------------------
    // 6. Sort latest detections first
    // ---------------------------------------

    usort($trackingLogs, function ($a, $b) {
        return $b['_sort_time'] <=> $a['_sort_time'];
    });

    $totalDetections = count($trackingLogs);

    $trackingLogs = array_slice($trackingLogs, 0, 100);


} catch (Throwable $e) {

    $errorMessage = "Firestore Error: " . $e->getMessage();
}


include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';

?>


<style>

/* ---------------------------------------
   STATISTICS
--------------------------------------- */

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
    font-size: 32px;
    line-height: 1.15;
    font-weight: 750;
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


/* ---------------------------------------
   SIMULATION PANEL
--------------------------------------- */

.simulation-panel {
    background: #ffffff;
    border: 1px solid #e7ebf0;
    border-radius: 12px;
    overflow: hidden;
}

.simulation-intro {
    background: #f4f8fd;
    border: 1px solid #dce9f7;
    border-radius: 9px;
    padding: 15px 17px;
    color: #475467;
    font-size: 13px;
    line-height: 1.6;
}

.simulation-antenna-card {
    height: 100%;
    padding: 20px;
    background: #ffffff;
    border: 1px solid #e5eaf0;
    border-radius: 11px;
    transition: border-color 0.2s ease;
}

.simulation-antenna-card:hover {
    border-color: #b8cce5;
}

.simulation-antenna-icon {
    width: 46px;
    height: 46px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    font-size: 21px;
}

.simulation-connection {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
    height: 100%;
    color: #667085;
}

.simulation-connection-line {
    height: 2px;
    flex: 1;
    max-width: 65px;
    background: #cbd5e1;
}

.simulation-distance {
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
    color: #475467;
}

.simulation-status {
    display: none;
    padding: 16px 18px;
    border-radius: 9px;
    margin-top: 22px;
    font-size: 14px;
    line-height: 1.6;
}

.simulation-status.active {
    display: block;
    background: #eef6ff;
    color: #17518a;
    border: 1px solid #cfe3fa;
}

.simulation-status.completed {
    display: block;
    background: #eaf8ef;
    color: #176b35;
    border: 1px solid #c8ead2;
}

.simulation-status.failed {
    display: block;
    background: #fff0f0;
    color: #a12626;
    border: 1px solid #f2cccc;
}

.simulation-status .status-heading {
    font-weight: 700;
    margin-bottom: 3px;
}

.simulation-action {
    min-height: 44px;
    height: 44px;
    font-weight: 600;
    white-space: nowrap;
}

.simulation-action:disabled {
    cursor: not-allowed;
    opacity: 0.65;
}


/* ---------------------------------------
   DROPDOWN AND BUTTON ALIGNMENT
--------------------------------------- */

.simulation-card-input {
    width: 100%;
}

.simulation-card-input .input-group-text,
.simulation-card-input .form-select {
    min-height: 44px;
    height: 44px;
}

.simulation-controls-row {
    align-items: flex-start !important;
}

.simulation-controls-row .simulation-action {
    margin-top: 0;
}


/* ---------------------------------------
   RESPONSIVE
--------------------------------------- */

@media (max-width: 767px) {

    .live-tracking-stat-card {
        min-height: 108px;
        padding: 18px;
    }

    .live-tracking-stat-card .stat-number {
        font-size: 29px;
    }

    .simulation-connection {
        min-height: 55px;
    }

    .simulation-connection-line {
        max-width: 45px;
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

                    <div>

                        <p class="stat-label">
                            Today's Detections
                        </p>

                        <h3 class="stat-number">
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

                    <div>

                        <p class="stat-label">
                            Active RFID Cards
                        </p>

                        <h3 class="stat-number">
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

                    <div>

                        <p class="stat-label">
                            Total Detection Records
                        </p>

                        <h3 class="stat-number">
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


    <!-- Error Message -->

    <?php if ($errorMessage): ?>

        <div class="alert alert-danger">

            <i class="bi bi-exclamation-triangle me-2"></i>

            <?= htmlspecialchars($errorMessage) ?>

        </div>

    <?php endif; ?>


    <!-- RFID Movement Simulation -->

    <div class="content-panel mb-4">

        <div class="panel-heading">

            <div>

                <h5 class="mb-1">
                    <i class="bi bi-broadcast me-2"></i>
                    RFID Movement Simulation
                </h5>

                <small class="text-muted">
                    Simulate asset movement between Antenna 1 and Antenna 2.
                </small>

            </div>

            <span class="badge bg-info text-dark">
                Simulation
            </span>

        </div>


        <div class="p-4">


            <!-- Information -->

            <div class="simulation-intro mb-4">

                <i class="bi bi-info-circle text-primary me-2"></i>

                This feature simulates RFID detections in software.
                When started, the selected RFID card will be detected by
                the two antennas in sequence. Both detection records will
                be saved to Firebase Firestore.

                <div class="mt-1">
                    <strong>Note:</strong>
                    This is a software simulation, not an actual physical
                    RFID reader detection.
                </div>

            </div>


            <?php if (
                count($availableCards) > 0 &&
                isset($antennas['antenna_1']) &&
                isset($antennas['antenna_2'])
            ): ?>


                <!-- RFID Card Selection -->

                <div class="mb-4">

                    <label
                        for="simulationCard"
                        class="form-label fw-semibold"
                    >

                        Select RFID Card
                        <span class="text-danger">*</span>

                    </label>


                    <div class="row g-3 simulation-controls-row">

                        <div class="col-12 col-lg-7 col-md-7">

                            <div class="input-group simulation-card-input">

                                <span class="input-group-text">
                                    <i class="bi bi-upc-scan"></i>
                                </span>

                                <select
                                    id="simulationCard"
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

                            <small class="text-muted d-block mt-2">
                                Only active RFID cards assigned to active assets are shown.
                            </small>

                        </div>


                        <div class="col-12 col-lg-3 col-md-3">

                            <button
                                type="button"
                                id="startSimulation"
                                class="btn btn-primary simulation-action w-100"
                            >

                                <i class="bi bi-play-circle me-2"></i>
                                Start Simulation

                            </button>

                        </div>

                    </div>

                </div>


                <!-- Antenna Movement Layout -->

                <div class="mt-4">

                    <div class="d-flex align-items-center justify-content-between mb-3">

                        <h6 class="fw-semibold mb-0">
                            Antenna Tracking Path
                        </h6>

                        <span class="badge bg-light text-dark border">
                            2 Active Antennas
                        </span>

                    </div>


                    <div class="row g-3 align-items-stretch">

                        <!-- Antenna 1 -->

                        <div class="col-md-5">

                            <div class="simulation-antenna-card">

                                <div class="d-flex align-items-center gap-3">

                                    <div class="simulation-antenna-icon bg-primary bg-opacity-10 text-primary">

                                        <i class="bi bi-broadcast-pin"></i>

                                    </div>

                                    <div>

                                        <div class="text-muted small">
                                            First / Second Detection
                                        </div>

                                        <h6 class="fw-bold mb-0">
                                            <?= htmlspecialchars(
                                                $antennas['antenna_1']['antenna_name'] ?? 'Antenna 1'
                                            ) ?>
                                        </h6>

                                    </div>

                                </div>


                                <div class="mt-3 small">

                                    <div class="mb-2">

                                        <span class="text-muted">
                                            Location:
                                        </span>

                                        <span class="fw-medium">
                                            <?= htmlspecialchars(
                                                $antennas['antenna_1']['location'] ?? 'Not specified'
                                            ) ?>
                                        </span>

                                    </div>

                                    <div>

                                        <span class="text-muted">
                                            Direction:
                                        </span>

                                        <span class="fw-medium">
                                            <?= htmlspecialchars(
                                                $antennas['antenna_1']['direction'] ?? 'Not specified'
                                            ) ?>
                                        </span>

                                    </div>

                                </div>

                            </div>

                        </div>


                        <!-- Connection -->

                        <div class="col-md-2">

                            <div class="simulation-connection">

                                <div class="simulation-connection-line"></div>

                                <div class="text-center">

                                    <i class="bi bi-arrow-left-right fs-4"></i>

                                    <div class="simulation-distance">

                                        <?php

                                        $antennaDistance =
                                            $antennas['antenna_1']['distance_from_other_antenna']
                                            ?? $antennas['antenna_2']['distance_from_other_antenna']
                                            ?? '';

                                        echo htmlspecialchars(
                                            $antennaDistance !== ''
                                                ? preg_replace(
                                                    '/\s*(meters?|metres?|m)\s*$/i',
                                                    '',
                                                    trim((string) $antennaDistance)
                                                ) . 'm'
                                                : 'Distance N/A'
                                        );

                                        ?>

                                    </div>

                                </div>

                                <div class="simulation-connection-line"></div>

                            </div>

                        </div>


                        <!-- Antenna 2 -->

                        <div class="col-md-5">

                            <div class="simulation-antenna-card">

                                <div class="d-flex align-items-center gap-3">

                                    <div class="simulation-antenna-icon bg-success bg-opacity-10 text-success">

                                        <i class="bi bi-broadcast-pin"></i>

                                    </div>

                                    <div>

                                        <div class="text-muted small">
                                            First / Second Detection
                                        </div>

                                        <h6 class="fw-bold mb-0">
                                            <?= htmlspecialchars(
                                                $antennas['antenna_2']['antenna_name'] ?? 'Antenna 2'
                                            ) ?>
                                        </h6>

                                    </div>

                                </div>


                                <div class="mt-3 small">

                                    <div class="mb-2">

                                        <span class="text-muted">
                                            Location:
                                        </span>

                                        <span class="fw-medium">
                                            <?= htmlspecialchars(
                                                $antennas['antenna_2']['location'] ?? 'Not specified'
                                            ) ?>
                                        </span>

                                    </div>

                                    <div>

                                        <span class="text-muted">
                                            Direction:
                                        </span>

                                        <span class="fw-medium">
                                            <?= htmlspecialchars(
                                                $antennas['antenna_2']['direction'] ?? 'Not specified'
                                            ) ?>
                                        </span>

                                    </div>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>


                <!-- Simulation Status -->

                <div
                    id="simulationStatus"
                    class="simulation-status"
                    role="status"
                    aria-live="polite"
                ></div>


            <?php elseif (count($availableCards) === 0): ?>

                <div class="alert alert-warning mb-0">

                    <i class="bi bi-exclamation-circle me-2"></i>

                    No active RFID cards assigned to active assets.
                    Please register and assign an RFID card first.

                </div>


            <?php else: ?>

                <div class="alert alert-warning mb-0">

                    <i class="bi bi-exclamation-circle me-2"></i>

                    Both Antenna 1 and Antenna 2 must be active in Firestore
                    to use the simulation.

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
                        <th>Detection Type</th>
                        <th>Movement Direction</th>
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

                                    <?php if (($log['detection_type'] ?? '') === 'Simulation'): ?>

                                        <span class="badge bg-info text-dark">
                                            Simulation
                                        </span>

                                    <?php else: ?>

                                        <span class="badge bg-warning text-dark">
                                            Manual Test
                                        </span>

                                    <?php endif; ?>

                                </td>


                                <td>

                                    <?= htmlspecialchars(
                                        $log['movement_direction'] ?? 'Not available'
                                    ) ?>

                                </td>


                                <td>

                                    <i class="bi bi-calendar3 text-muted me-1"></i>

                                    <?= htmlspecialchars($log['detected_at']) ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>


                    <?php else: ?>

                        <tr>

                            <td colspan="9" class="text-center py-5">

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


<!-- Automatic RFID Simulation -->

<script>

document.addEventListener('DOMContentLoaded', function () {

    const startButton = document.getElementById('startSimulation');

    const cardSelect = document.getElementById('simulationCard');

    const statusBox = document.getElementById('simulationStatus');

    if (!startButton || !cardSelect || !statusBox) {
        return;
    }


    // Wait for a specified time
    function wait(milliseconds) {

        return new Promise(resolve => {
            setTimeout(resolve, milliseconds);
        });

    }


    // Display simulation status
    function showStatus(message, statusClass) {

        statusBox.className = 'simulation-status ' + statusClass;

        statusBox.textContent = message;

    }


    // Send one antenna detection to PHP
    async function recordDetection(
        cardId,
        antennaId,
        simulationId,
        movementDirection,
        sequence
    ) {

        const formData = new FormData();

        formData.append('action', 'simulation_detection');

        formData.append('rfid_card_id', cardId);

        formData.append('antenna_id', antennaId);

        formData.append('simulation_id', simulationId);

        formData.append('movement_direction', movementDirection);

        formData.append('sequence', sequence);


        const response = await fetch(window.location.href, {

            method: 'POST',

            body: formData

        });


        const result = await response.json();

        if (!response.ok || !result.success) {

            throw new Error(
                result.message || 'Could not save the detection.'
            );

        }

        return result;

    }


    // Start simulation
    startButton.addEventListener('click', async function () {

        const selectedCardId = cardSelect.value;

        if (!selectedCardId) {

            showStatus(
                'Please select an RFID card before starting the simulation.',
                'failed'
            );

            return;
        }


        startButton.disabled = true;

        cardSelect.disabled = true;

        startButton.innerHTML =
            '<span class="spinner-border spinner-border-sm me-2"></span> Simulation Running...';


        try {

            // Randomly choose movement direction
            const directions = [
                'Antenna 1 -> Antenna 2',
                'Antenna 2 -> Antenna 1'
            ];

            const movementDirection =
                directions[Math.floor(Math.random() * directions.length)];


            // Create a unique simulation ID
            const simulationId =
                'SIM-' + Date.now() + '-' +
                Math.floor(Math.random() * 100000);


            // Determine antenna sequence
            let firstAntenna;
            let secondAntenna;

            if (movementDirection === 'Antenna 1 -> Antenna 2') {

                firstAntenna = 'antenna_1';

                secondAntenna = 'antenna_2';

            } else {

                firstAntenna = 'antenna_2';

                secondAntenna = 'antenna_1';

            }


            // First detection
            showStatus(
                'Simulation started. Movement direction: ' +
                movementDirection +
                '. Recording the first antenna detection...',
                'active'
            );


            await recordDetection(
                selectedCardId,
                firstAntenna,
                simulationId,
                movementDirection,
                1
            );


            showStatus(
                'First detection completed. ' +
                (firstAntenna === 'antenna_1' ? 'Antenna 1' : 'Antenna 2') +
                ' detected the RFID tag. Waiting for the second antenna...',
                'active'
            );


            // Wait 2 seconds between detections
            await wait(2000);


            // Second detection
            await recordDetection(
                selectedCardId,
                secondAntenna,
                simulationId,
                movementDirection,
                2
            );


            showStatus(
                'Simulation completed successfully! ' +
                movementDirection +
                '. Both antenna detections have been saved to Firestore. Refreshing records...',
                'completed'
            );


            // Refresh to display updated records
            await wait(1500);

            window.location.reload();


        } catch (error) {

            showStatus(
                'Simulation failed: ' + error.message,
                'failed'
            );

            startButton.disabled = false;

            cardSelect.disabled = false;

            startButton.innerHTML =
                '<i class="bi bi-play-circle me-2"></i> Start Simulation';

        }

    });

});

</script>


<?php include __DIR__ . '/../includes/footer.php'; ?>
