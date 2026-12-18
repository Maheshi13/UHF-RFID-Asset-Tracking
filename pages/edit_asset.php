
<?php

require_once __DIR__ . '/../firestore.php';

$message = "";

// Get Firestore document ID from URL
$id = $_GET['id'] ?? '';

if ($id === '' || !preg_match('/^[a-zA-Z0-9_-]+$/', $id)) {
    die("Invalid asset ID");
}

try {

    $assetRef = $firestore
        ->collection('assets')
        ->document($id);

    $snapshot = $assetRef->snapshot();

    if (!$snapshot->exists()) {
        die("Asset not found");
    }

    $asset = $snapshot->data();

} catch (Throwable $e) {

    die("Firestore Error: " . htmlspecialchars($e->getMessage()));
}


if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $asset_code = trim($_POST['asset_code'] ?? '');
    $asset_name = trim($_POST['asset_name'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $status = $_POST['status'] ?? 'Active';

    $allowedStatuses = [
        'Active',
        'Inactive',
        'Under Maintenance'
    ];

    if ($asset_code === '' || $asset_name === '') {

        $message = "Asset Code and Asset Name are required.";

    } elseif (!in_array($status, $allowedStatuses, true)) {

        $message = "Invalid asset status.";

    } else {

        try {

            // Check duplicate Asset Code
            $existingAssets = $firestore
                ->collection('assets')
                ->where('asset_code', '=', $asset_code)
                ->documents();

            $duplicate = false;

            foreach ($existingAssets as $document) {

                if ($document->exists() && $document->id() !== $id) {
                    $duplicate = true;
                    break;
                }
            }

            if ($duplicate) {

                $message = "Unable to update. This Asset Code already exists.";

            } else {

                // Update existing Firestore document
                $assetRef->update([
                    [
                        'path' => 'asset_code',
                        'value' => $asset_code
                    ],
                    [
                        'path' => 'asset_name',
                        'value' => $asset_name
                    ],
                    [
                        'path' => 'category',
                        'value' => $category
                    ],
                    [
                        'path' => 'location',
                        'value' => $location
                    ],
                    [
                        'path' => 'status',
                        'value' => $status
                    ]
                ]);

                header("Location: assets.php");
                exit;
            }

        } catch (Throwable $e) {

            $message = "Firestore Error: " . $e->getMessage();

        }
    }

    // Keep entered values if validation fails
    $asset['asset_code'] = $asset_code;
    $asset['asset_name'] = $asset_name;
    $asset['category'] = $category;
    $asset['location'] = $location;
    $asset['status'] = $status;
}


// Available categories
$categories = [
    'Computer',
    'Printer',
    'Network Equipment',
    'Office Equipment',
    'Other'
];

// Preserve an existing custom category
$currentCategory = $asset['category'] ?? '';

if ($currentCategory !== '' && !in_array($currentCategory, $categories, true)) {
    $categories[] = $currentCategory;
}

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';

?>

<div class="main-content">

    <!-- Page Heading -->
    <div class="page-heading">

        <h2>
            <i class="bi bi-pencil-square me-2"></i>
            Edit Asset
        </h2>

        <p>Update the registered asset information.</p>

    </div>


    <!-- Error Message -->
    <?php if ($message !== ''): ?>

        <div class="alert alert-danger">
            <i class="bi bi-exclamation-triangle me-2"></i>
            <?= htmlspecialchars($message) ?>
        </div>

    <?php endif; ?>


    <!-- Form Panel -->
    <div class="content-panel">

        <div class="mb-4">

            <h5 class="panel-heading mb-1">
                <i class="bi bi-box-seam me-2"></i>
                Asset Information
            </h5>

            <small class="text-secondary">
                Edit the asset details and save your changes.
                Fields marked with * are required.
            </small>

        </div>


        <form method="POST">

            <div class="row g-4">

                <!-- Asset Code -->
                <div class="col-md-6">

                    <label class="form-label fw-semibold">
                        Asset Code <span class="text-danger">*</span>
                    </label>

                    <div class="input-group">

                        <span class="input-group-text bg-white">
                            <i class="bi bi-upc-scan"></i>
                        </span>

                        <input
                            type="text"
                            name="asset_code"
                            class="form-control"
                            value="<?= htmlspecialchars($asset['asset_code'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                            required
                        >

                    </div>

                </div>


                <!-- Asset Name -->
                <div class="col-md-6">

                    <label class="form-label fw-semibold">
                        Asset Name <span class="text-danger">*</span>
                    </label>

                    <div class="input-group">

                        <span class="input-group-text bg-white">
                            <i class="bi bi-box"></i>
                        </span>

                        <input
                            type="text"
                            name="asset_name"
                            class="form-control"
                            value="<?= htmlspecialchars($asset['asset_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                            required
                        >

                    </div>

                </div>


                <!-- Category -->
                <div class="col-md-6">

                    <label class="form-label fw-semibold">
                        Category
                    </label>

                    <div class="input-group">

                        <span class="input-group-text bg-white">
                            <i class="bi bi-tags"></i>
                        </span>

                        <select name="category" class="form-select">

                            <?php foreach ($categories as $cat): ?>

                                <option
                                    value="<?= htmlspecialchars($cat, ENT_QUOTES, 'UTF-8') ?>"
                                    <?= ($asset['category'] ?? '') === $cat ? 'selected' : '' ?>
                                >
                                    <?= htmlspecialchars($cat) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                </div>


                <!-- Location -->
                <div class="col-md-6">

                    <label class="form-label fw-semibold">
                        Location
                    </label>

                    <div class="input-group">

                        <span class="input-group-text bg-white">
                            <i class="bi bi-geo-alt"></i>
                        </span>

                        <input
                            type="text"
                            name="location"
                            class="form-control"
                            value="<?= htmlspecialchars($asset['location'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        >

                    </div>

                </div>


                <!-- Status -->
                <div class="col-md-6">

                    <label class="form-label fw-semibold">
                        Asset Status
                    </label>

                    <div class="input-group">

                        <span class="input-group-text bg-white">
                            <i class="bi bi-toggle-on"></i>
                        </span>

                        <select name="status" class="form-select">

                            <option value="Active"
                                <?= ($asset['status'] ?? '') === 'Active' ? 'selected' : '' ?>>
                                Active
                            </option>

                            <option value="Inactive"
                                <?= ($asset['status'] ?? '') === 'Inactive' ? 'selected' : '' ?>>
                                Inactive
                            </option>

                            <option value="Under Maintenance"
                                <?= ($asset['status'] ?? '') === 'Under Maintenance' ? 'selected' : '' ?>>
                                Under Maintenance
                            </option>

                        </select>

                    </div>

                </div>

            </div>


            <!-- Form Buttons -->
            <div class="d-flex justify-content-end gap-2 border-top pt-4 mt-4">

                <a href="assets.php" class="btn btn-outline-secondary">
                    <i class="bi bi-x-lg me-1"></i>
                    Cancel
                </a>

                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check-lg me-1"></i>
                    Update Asset
                </button>

            </div>

        </form>

    </div>

</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
