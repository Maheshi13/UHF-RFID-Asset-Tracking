<?php

require_once __DIR__ . '/../firestore.php';

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';

$assets = [];
$error = '';

try {

    // Get assets from Firebase Firestore
    $documents = $firestore->collection('assets')->documents();

    foreach ($documents as $document) {

        if ($document->exists()) {

            $asset = $document->data();

            // Keep Firestore document ID for Edit and Delete links
            $asset['id'] = $document->id();

            $assets[] = $asset;
        }
    }

} catch (Throwable $e) {

    $error = $e->getMessage();
}
usort($assets, function ($a, $b) {
    return strnatcasecmp(
        $a['asset_code'] ?? '',
        $b['asset_code'] ?? ''
    );
});

$totalAssets = count($assets);

?>

<div class="main-content">

    <!-- Page Heading -->
    <div class="page-heading d-flex justify-content-between align-items-center flex-wrap gap-3">

        <div>
            <h2>
                <i class="bi bi-box-seam me-2"></i>
                Asset Management
            </h2>

            <p>Manage and monitor all registered company assets.</p>
        </div>

        <a href="add_asset.php" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i>
            Add New Asset
        </a>

    </div>


    <?php if ($error !== ''): ?>

        <div class="alert alert-danger mt-4">
            <i class="bi bi-exclamation-triangle me-2"></i>
            Firestore Error: <?= htmlspecialchars($error) ?>
        </div>

    <?php else: ?>


        <!-- Asset Summary -->
        <div class="row g-3 mb-4">

            <div class="col-md-4">

                <div class="stat-card">

                    <div class="stat-card-content">

                        <div>
                            <h6>Total Registered Assets</h6>
                            <h2><?= $totalAssets ?></h2>
                        </div>

                        <div class="stat-icon icon-blue">
                            <i class="bi bi-box-seam"></i>
                        </div>

                    </div>

                </div>

            </div>

        </div>


        <!-- Asset Table Panel -->
        <div class="content-panel">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">

                <h5 class="panel-heading mb-0">
                    <i class="bi bi-list-ul me-2"></i>
                    Registered Assets
                </h5>

                <span class="badge text-bg-primary px-3 py-2">
                    <?= $totalAssets ?> Assets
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
                            id="assetSearch"
                            class="form-control"
                            placeholder="Search by asset code, name, category or location..."
                        >

                    </div>

                </div>


                <div class="col-md-5">

                    <select id="statusFilter" class="form-select">

                        <option value="">All Statuses</option>
                        <option value="Active">Active</option>
                        <option value="Inactive">Inactive</option>
                        <option value="Under Maintenance">Under Maintenance</option>

                    </select>

                </div>

            </div>


            <!-- Assets Table -->
            <div class="table-responsive">

                <table class="table table-hover" id="assetsTable">

                    <thead>

                        <tr>
                            <th>Asset Code</th>
                            <th>Asset Name</th>
                            <th>Category</th>
                            <th>Location</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>

                    </thead>


                    <tbody id="assetsTableBody">

                    <?php if ($totalAssets > 0): ?>

                        <?php foreach ($assets as $asset): ?>

                            <?php
                                $status = $asset['status'] ?? 'Active';

                                $statusClass = 'text-bg-success';

                                if ($status === 'Inactive') {
                                    $statusClass = 'text-bg-secondary';
                                } elseif ($status === 'Under Maintenance') {
                                    $statusClass = 'text-bg-warning';
                                }
                            ?>

                            <tr
                                class="asset-row"
                                data-search="<?= htmlspecialchars(
                                    strtolower(
                                        ($asset['asset_code'] ?? '') . ' ' .
                                        ($asset['asset_name'] ?? '') . ' ' .
                                        ($asset['category'] ?? '') . ' ' .
                                        ($asset['location'] ?? '')
                                    ),
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>"
                                data-status="<?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>"
                            >

                                <td>
                                    <strong>
                                        <?= htmlspecialchars($asset['asset_code'] ?? '') ?>
                                    </strong>
                                </td>


                                <td>
                                    <?= htmlspecialchars($asset['asset_name'] ?? '') ?>
                                </td>


                                <td>
                                    <?= htmlspecialchars($asset['category'] ?? '') ?>
                                </td>


                                <td>
                                    <i class="bi bi-geo-alt text-secondary me-1"></i>
                                    <?= htmlspecialchars($asset['location'] ?? '') ?>
                                </td>


                                <td>
                                    <span class="badge <?= $statusClass ?> px-3 py-2">
                                        <?= htmlspecialchars($status) ?>
                                    </span>
                                </td>


                                <td>

                                    <div class="d-flex gap-2">

                                        <a
                                            href="edit_asset.php?id=<?= urlencode($asset['id']) ?>"
                                            class="btn btn-sm btn-primary"
                                            title="Edit Asset"
                                        >
                                            <i class="bi bi-pencil-square"></i>
                                            Edit
                                        </a>


                                        <a
                                            href="delete_asset.php?id=<?= urlencode($asset['id']) ?>"
                                            class="btn btn-sm btn-danger"
                                            title="Delete Asset"
                                            onclick="return confirm('Are you sure you want to delete this asset?');"
                                        >
                                            <i class="bi bi-trash"></i>
                                            Delete
                                        </a>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>


                    <?php else: ?>

                        <tr>
                            <td colspan="6" class="text-center py-5 text-secondary">

                                <i class="bi bi-inbox fs-2 d-block mb-2"></i>

                                No assets found in Firestore.

                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>


            <!-- Search Result Count -->
            <div class="d-flex justify-content-between align-items-center mt-3">

                <small class="text-secondary" id="assetCount">
                    Showing <?= $totalAssets ?> of <?= $totalAssets ?> assets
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


<!-- Asset Search and Filter -->
<script>

document.addEventListener('DOMContentLoaded', function () {

    const searchInput = document.getElementById('assetSearch');
    const statusFilter = document.getElementById('statusFilter');
    const clearButton = document.getElementById('clearFilters');
    const tableBody = document.getElementById('assetsTableBody');
    const assetCount = document.getElementById('assetCount');

    if (!searchInput || !statusFilter || !tableBody || !assetCount) {
        return;
    }

    const assetRows = Array.from(
        tableBody.querySelectorAll('.asset-row')
    );

    const total = assetRows.length;

    function filterAssets() {

        const searchValue = searchInput.value.toLowerCase().trim();
        const selectedStatus = statusFilter.value;

        let visibleCount = 0;

        assetRows.forEach(function (row) {

            const searchableText = row.dataset.search || '';
            const assetStatus = row.dataset.status || '';

            const matchesSearch = searchableText.includes(searchValue);

            const matchesStatus =
                selectedStatus === '' || assetStatus === selectedStatus;

            const shouldShow = matchesSearch && matchesStatus;

            row.style.display = shouldShow ? '' : 'none';

            if (shouldShow) {
                visibleCount++;
            }

        });

        // Show message when no matching assets are found
        let noResultsRow = document.getElementById('noSearchResults');

        if (visibleCount === 0 && total > 0) {

            if (!noResultsRow) {

                noResultsRow = document.createElement('tr');
                noResultsRow.id = 'noSearchResults';

                noResultsRow.innerHTML = `
                    <td colspan="6" class="text-center py-5 text-secondary">
                        <i class="bi bi-search fs-2 d-block mb-2"></i>
                        No matching assets found.
                    </td>
                `;

                tableBody.appendChild(noResultsRow);
            }

        } else if (noResultsRow) {

            noResultsRow.remove();
        }

        assetCount.textContent =
            `Showing ${visibleCount} of ${total} assets`;

    }

    searchInput.addEventListener('input', filterAssets);

    statusFilter.addEventListener('change', filterAssets);

    clearButton.addEventListener('click', function () {

        searchInput.value = '';
        statusFilter.value = '';

        filterAssets();

    });

});

</script>


<?php include __DIR__ . '/../includes/footer.php'; ?>
