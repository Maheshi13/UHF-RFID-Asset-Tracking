
<?php

require_once __DIR__ . '/../firestore.php';

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';

$cards = [];
$error = '';

try {

    // Get all assets from Firestore
    $assets = [];

    $assetDocuments = $firestore->collection('assets')->documents();

    foreach ($assetDocuments as $assetDocument) {

        if ($assetDocument->exists()) {

            $assetData = $assetDocument->data();

            $assets[$assetDocument->id()] = $assetData;
        }
    }

    // Get all RFID cards from Firestore
    $cardDocuments = $firestore->collection('rfid_cards')->documents();

    foreach ($cardDocuments as $cardDocument) {

        if ($cardDocument->exists()) {

            $card = $cardDocument->data();

            // Keep Firestore document ID for actions
            $card['id'] = $cardDocument->id();

            // Get assigned asset details
            $assetId = $card['asset_id'] ?? '';

            if ($assetId !== '' && isset($assets[$assetId])) {

                $card['asset_code'] = $assets[$assetId]['asset_code'] ?? '';
                $card['asset_name'] = $assets[$assetId]['asset_name'] ?? '';

            } else {

                $card['asset_code'] = 'Not Assigned';
                $card['asset_name'] = 'Not Assigned';
            }

            $cards[] = $card;
        }
    }

} catch (Throwable $e) {

    $error = $e->getMessage();
}


// Sort RFID tags by UID in ascending order
usort($cards, function ($a, $b) {
    return strnatcasecmp(
        $a['tag_uid'] ?? '',
        $b['tag_uid'] ?? ''
    );
});


// Calculate RFID statistics
$totalCards = count($cards);
$activeCards = 0;
$inactiveCards = 0;

foreach ($cards as $card) {

    if (($card['status'] ?? 'Active') === 'Active') {
        $activeCards++;
    } else {
        $inactiveCards++;
    }
}

?>

<div class="main-content">

    <!-- Page Heading -->
    <div class="page-heading d-flex justify-content-between align-items-center flex-wrap gap-3">

        <div>
            <h2>
                <i class="bi bi-upc-scan me-2"></i>
                RFID Card Management
            </h2>

            <p>Manage RFID tags assigned to company assets.</p>
        </div>

        <a href="add_rfid.php" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i>
            Register RFID Tag
        </a>

    </div>


    <?php if ($error !== ''): ?>

        <div class="alert alert-danger mt-4">
            <i class="bi bi-exclamation-triangle me-2"></i>
            Firestore Error: <?= htmlspecialchars($error) ?>
        </div>

    <?php else: ?>


        <!-- RFID Statistics -->
        <div class="row g-3 mb-4">

            <div class="col-md-4">

                <div class="stat-card">
                    <div class="stat-card-content">

                        <div>
                            <h6>Total RFID Tags</h6>
                            <h2><?= $totalCards ?></h2>
                        </div>

                        <div class="stat-icon icon-blue">
                            <i class="bi bi-upc-scan"></i>
                        </div>

                    </div>
                </div>

            </div>


            <div class="col-md-4">

                <div class="stat-card">
                    <div class="stat-card-content">

                        <div>
                            <h6>Active RFID Tags</h6>
                            <h2><?= $activeCards ?></h2>
                        </div>

                        <div class="stat-icon icon-green">
                            <i class="bi bi-check-circle"></i>
                        </div>

                    </div>
                </div>

            </div>


            <div class="col-md-4">

                <div class="stat-card">
                    <div class="stat-card-content">

                        <div>
                            <h6>Inactive RFID Tags</h6>
                            <h2><?= $inactiveCards ?></h2>
                        </div>

                        <div class="stat-icon icon-gray">
                            <i class="bi bi-pause-circle"></i>
                        </div>

                    </div>
                </div>

            </div>

        </div>


        <!-- RFID Table Panel -->
        <div class="content-panel">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">

                <h5 class="panel-heading mb-0">
                    <i class="bi bi-list-ul me-2"></i>
                    Registered RFID Tags
                </h5>

                <span class="badge text-bg-primary px-3 py-2">
                    <?= $totalCards ?> Tags
                </span>

            </div>


            <!-- Search and Filter -->
            <div class="row g-3 mb-4">

                <div class="col-md-7">

                    <div class="input-group">

                        <span class="input-group-text bg-white">
                            <i class="bi bi-search"></i>
                        </span>

                        <input
                            type="text"
                            id="rfidSearch"
                            class="form-control"
                            placeholder="Search by RFID UID, asset code or asset name..."
                        >

                    </div>

                </div>


                <div class="col-md-5">

                    <select id="statusFilter" class="form-select">

                        <option value="">All Statuses</option>
                        <option value="Active">Active</option>
                        <option value="Inactive">Inactive</option>

                    </select>

                </div>

            </div>


            <!-- RFID Table -->
            <div class="table-responsive">

                <table class="table table-hover" id="rfidTable">

                    <thead>

                        <tr>
                            <th>RFID Tag UID</th>
                            <th>Asset Code</th>
                            <th>Asset Name</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>

                    </thead>


                    <tbody id="rfidTableBody">

                    <?php if ($totalCards > 0): ?>

                        <?php foreach ($cards as $card): ?>

                            <?php

                            $status = $card['status'] ?? 'Active';

                            $statusClass = $status === 'Active'
                                ? 'text-bg-success'
                                : 'text-bg-secondary';

                            ?>

                            <tr
                                class="rfid-row"
                                data-search="<?= htmlspecialchars(
                                    strtolower(
                                        ($card['tag_uid'] ?? '') . ' ' .
                                        ($card['asset_code'] ?? '') . ' ' .
                                        ($card['asset_name'] ?? '')
                                    ),
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>"
                                data-status="<?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>"
                            >

                                <!-- RFID UID -->
                                <td>
                                    <strong>
                                        <?= htmlspecialchars($card['tag_uid'] ?? '') ?>
                                    </strong>
                                </td>


                                <!-- Asset Code -->
                                <td>

                                    <?php if (($card['asset_code'] ?? '') === 'Not Assigned'): ?>

                                        <span class="text-secondary">
                                            Not Assigned
                                        </span>

                                    <?php else: ?>

                                        <?= htmlspecialchars($card['asset_code']) ?>

                                    <?php endif; ?>

                                </td>


                                <!-- Asset Name -->
                                <td>
                                    <?= htmlspecialchars($card['asset_name']) ?>
                                </td>


                                <!-- Status -->
                                <td>
                                    <span class="badge <?= $statusClass ?> px-3 py-2">
                                        <?= htmlspecialchars($status) ?>
                                    </span>
                                </td>


                                <!-- Actions -->
                                <td>

                                    <div class="d-flex gap-2 flex-wrap">

                                        <?php if ($status === 'Active'): ?>

                                            <a
                                                href="toggle_rfid.php?id=<?= urlencode($card['id']) ?>"
                                                class="btn btn-sm btn-warning"
                                                title="Deactivate RFID Tag"
                                                onclick="return confirm('Deactivate this RFID tag?')"
                                            >
                                                <i class="bi bi-pause-circle me-1"></i>
                                                Deactivate
                                            </a>

                                        <?php else: ?>

                                            <a
                                                href="toggle_rfid.php?id=<?= urlencode($card['id']) ?>"
                                                class="btn btn-sm btn-success"
                                                title="Activate RFID Tag"
                                                onclick="return confirm('Activate this RFID tag?')"
                                            >
                                                <i class="bi bi-check-circle me-1"></i>
                                                Activate
                                            </a>

                                        <?php endif; ?>


                                        <a
                                            href="unassign_rfid.php?id=<?= urlencode($card['id']) ?>"
                                            class="btn btn-sm btn-danger"
                                            title="Unassign RFID Tag"
                                            onclick="return confirm('Unassign this RFID tag from the asset?')"
                                        >
                                            <i class="bi bi-link-45deg me-1"></i>
                                            Unassign
                                        </a>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>


                    <?php else: ?>

                        <tr>
                            <td colspan="5" class="text-center py-5 text-secondary">

                                <i class="bi bi-upc-scan fs-2 d-block mb-2"></i>

                                No RFID tags registered yet.

                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>


            <!-- Search Result Count -->
            <div class="d-flex justify-content-between align-items-center mt-3">

                <small class="text-secondary" id="rfidCount">
                    Showing <?= $totalCards ?> of <?= $totalCards ?> RFID tags
                </small>

                <button
                    type="button"
                    class="btn btn-sm btn-outline-secondary"
                    id="clearFilters"
                >
                    <i class="bi bi-arrow-counterclockwise me-1"></i>
                    Clear Filters
                </button>

            </div>

        </div>

    <?php endif; ?>

</div>


<!-- RFID Search and Filter -->
<script>

document.addEventListener('DOMContentLoaded', function () {

    const searchInput = document.getElementById('rfidSearch');
    const statusFilter = document.getElementById('statusFilter');
    const clearButton = document.getElementById('clearFilters');
    const tableBody = document.getElementById('rfidTableBody');
    const rfidCount = document.getElementById('rfidCount');

    if (!searchInput || !statusFilter || !tableBody || !rfidCount) {
        return;
    }

    const rfidRows = Array.from(
        tableBody.querySelectorAll('.rfid-row')
    );

    const total = rfidRows.length;

    function filterRFID() {

        const searchValue = searchInput.value.toLowerCase().trim();
        const selectedStatus = statusFilter.value;

        let visibleCount = 0;

        rfidRows.forEach(function (row) {

            const searchableText = row.dataset.search || '';
            const cardStatus = row.dataset.status || '';

            const matchesSearch = searchableText.includes(searchValue);

            const matchesStatus =
                selectedStatus === '' || cardStatus === selectedStatus;

            const shouldShow = matchesSearch && matchesStatus;

            row.style.display = shouldShow ? '' : 'none';

            if (shouldShow) {
                visibleCount++;
            }

        });


        // Show message when no matching RFID tags are found
        let noResultsRow = document.getElementById('noRfidResults');

        if (visibleCount === 0 && total > 0) {

            if (!noResultsRow) {

                noResultsRow = document.createElement('tr');
                noResultsRow.id = 'noRfidResults';

                noResultsRow.innerHTML = `
                    <td colspan="5" class="text-center py-5 text-secondary">
                        <i class="bi bi-search fs-2 d-block mb-2"></i>
                        No matching RFID tags found.
                    </td>
                `;

                tableBody.appendChild(noResultsRow);
            }

        } else if (noResultsRow) {

            noResultsRow.remove();
        }


        rfidCount.textContent =
            `Showing ${visibleCount} of ${total} RFID tags`;

    }


    searchInput.addEventListener('input', filterRFID);

    statusFilter.addEventListener('change', filterRFID);


    clearButton.addEventListener('click', function () {

        searchInput.value = '';
        statusFilter.value = '';

        filterRFID();

    });

});

</script>


<?php include __DIR__ . '/../includes/footer.php'; ?>
