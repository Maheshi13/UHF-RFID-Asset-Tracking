
<?php

require_once __DIR__ . '/../firestore.php';

$message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $asset_code = trim($_POST['asset_code'] ?? '');
    $asset_name = trim($_POST['asset_name'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $location = trim($_POST['location'] ?? '');

    if ($asset_code === '' || $asset_name === '') {

        $message = "Asset Code and Asset Name are required.";

    } else {

        try {

            // Check whether the Asset Code already exists
            $existingAssets = $firestore
                ->collection('assets')
                ->where('asset_code', '=', $asset_code)
                ->documents();

            $duplicate = false;

            foreach ($existingAssets as $document) {

                if ($document->exists()) {
                    $duplicate = true;
                    break;
                }
            }

            if ($duplicate) {

                $message = "Error: This Asset Code already exists.";

            } else {

                // Create a new Firestore document
                $newAsset = $firestore
                    ->collection('assets')
                    ->newDocument();

                $newAsset->set([
                    'asset_code' => $asset_code,
                    'asset_name' => $asset_name,
                    'category' => $category,
                    'location' => $location,
                    'status' => 'Active',
                    'created_at' => new DateTime()
                ]);

                header("Location: assets.php");
                exit;
            }

        } catch (Throwable $e) {

            $message = "Firestore Error: " . $e->getMessage();

        }
    }
}

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';

$categories = [
    'Computer',
    'Printer',
    'Network Equipment',
    'Office Equipment',
    'Other'
];

$selectedCategory = $_POST['category'] ?? 'Computer';

?>

<div class="main-content">

    <!-- Page Heading -->
    <div class="page-heading">

        <h2>
            <i class="bi bi-plus-square me-2"></i>
            Add New Asset
        </h2>

        <p>Register a new company asset in the tracking system.</p>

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
                Enter the details of the asset below.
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
                            placeholder="Enter asset code"
                            value="<?= htmlspecialchars($_POST['asset_code'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                            required
                        >

                    </div>

                    <small class="text-secondary">
                        Enter a unique identification code.
                    </small>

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
                            placeholder="Enter asset name"
                            value="<?= htmlspecialchars($_POST['asset_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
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
                                    <?= $selectedCategory === $cat ? 'selected' : '' ?>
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
                            placeholder="Enter asset location"
                            value="<?= htmlspecialchars($_POST['location'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        >

                    </div>

                </div>

            </div>


            <!-- Default Status Information -->
            <div class="alert alert-light border mt-4 mb-4">

                <i class="bi bi-info-circle text-primary me-2"></i>

                New assets will automatically be registered with
                <span class="badge text-bg-success">Active</span>
                status.

            </div>


            <!-- Form Buttons -->
            <div class="d-flex justify-content-end gap-2 border-top pt-4">

                <a href="assets.php" class="btn btn-outline-secondary">
                    <i class="bi bi-x-lg me-1"></i>
                    Cancel
                </a>

                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check-lg me-1"></i>
                    Save Asset
                </button>

            </div>

        </form>

    </div>

</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
