
<?php

require_once __DIR__ . '/../firestore.php';

$message = '';
$assets = [];

$tag_uid = '';
$selectedAssetId = '';

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $tag_uid = trim($_POST['tag_uid'] ?? '');
    $selectedAssetId = trim($_POST['asset_id'] ?? '');

    if ($tag_uid === '' || $selectedAssetId === '') {

        $message = "Please enter the RFID Tag UID and select an asset.";

    } else {

        try {

            // Check whether the selected asset exists
            $assetRef = $firestore->collection('assets')
                ->document($selectedAssetId);

            $assetSnapshot = $assetRef->snapshot();

            if (!$assetSnapshot->exists()) {

                $message = "Selected asset was not found.";

            } else {

                // Check whether this asset already has an RFID card
                $assignedCards = $firestore->collection('rfid_cards')
                    ->where('asset_id', '=', $selectedAssetId)
                    ->documents();

                $alreadyAssigned = false;

                foreach ($assignedCards as $card) {
                    if ($card->exists()) {
                        $alreadyAssigned = true;
                        break;
                    }
                }

                if ($alreadyAssigned) {

                    $message = "This asset already has an RFID card assigned.";

                } else {

                    // Check whether this RFID UID already exists
                    $existingCards = $firestore->collection('rfid_cards')
                        ->where('tag_uid', '=', $tag_uid)
                        ->documents();

                    $existingCard = null;

                    foreach ($existingCards as $card) {
                        if ($card->exists()) {
                            $existingCard = $card;
                            break;
                        }
                    }

                    if ($existingCard !== null) {

                        // Reuse an existing unassigned RFID card
                        $existingData = $existingCard->data();

                        $existingAssetId = $existingData['asset_id'] ?? null;

                        if ($existingAssetId !== null && $existingAssetId !== '') {

                            $message = "This RFID tag is already assigned to another asset.";

                        } else {

                            // Assign the existing RFID tag to the selected asset
                            $existingCard->reference()->update([
                                [
                                    'path' => 'asset_id',
                                    'value' => $selectedAssetId
                                ],
                                [
                                    'path' => 'status',
                                    'value' => 'Active'
                                ]
                            ]);

                            header("Location: rfid_cards.php");
                            exit;
                        }

                    } else {

                        // Create a new RFID card document
                        $newCard = $firestore->collection('rfid_cards')
                            ->newDocument();

                        $newCard->set([
                            'tag_uid' => $tag_uid,
                            'asset_id' => $selectedAssetId,
                            'status' => 'Active',
                            'created_at' => new DateTime()
                        ]);

                        header("Location: rfid_cards.php");
                        exit;
                    }
                }
            }

        } catch (Throwable $e) {

            $message = "Firestore Error: " . $e->getMessage();

        }
    }
}


// Load assets that do not already have RFID cards
try {

    $assetDocuments = $firestore->collection('assets')->documents();

    foreach ($assetDocuments as $document) {

        if (!$document->exists()) {
            continue;
        }

        $asset = $document->data();
        $assetId = $document->id();

        $assignedCards = $firestore->collection('rfid_cards')
            ->where('asset_id', '=', $assetId)
            ->documents();

        $isAssigned = false;

        foreach ($assignedCards as $card) {
            if ($card->exists()) {
                $isAssigned = true;
                break;
            }
        }

        if (!$isAssigned) {

            $asset['id'] = $assetId;
            $assets[] = $asset;
        }
    }

    // Sort available assets by Asset Code
    usort($assets, function ($a, $b) {
        return strnatcasecmp(
            $a['asset_code'] ?? '',
            $b['asset_code'] ?? ''
        );
    });

} catch (Throwable $e) {

    $message = "Firestore Error: " . $e->getMessage();

}

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';

?>

<div class="main-content">

    <!-- Page Heading -->
    <div class="page-heading">

        <h2>
            <i class="bi bi-upc-scan me-2"></i>
            Register RFID Tag
        </h2>

        <p>Register a new RFID tag and assign it to a company asset.</p>

    </div>


    <!-- Error Message -->
    <?php if ($message !== ''): ?>

        <div class="alert alert-danger">
            <i class="bi bi-exclamation-triangle me-2"></i>
            <?= htmlspecialchars($message) ?>
        </div>

    <?php endif; ?>


    <!-- Registration Form -->
    <div class="content-panel">

        <div class="mb-4">

            <h5 class="panel-heading mb-1">
                <i class="bi bi-card-checklist me-2"></i>
                RFID Tag Information
            </h5>

            <small class="text-secondary">
                Enter the RFID tag identifier and select the asset to assign it to.
            </small>

        </div>


        <form method="POST">

            <div class="row g-4">

                <!-- RFID UID -->
                <div class="col-md-6">

                    <label class="form-label fw-semibold">
                        RFID Tag UID <span class="text-danger">*</span>
                    </label>

                    <div class="input-group">

                        <span class="input-group-text bg-white">
                            <i class="bi bi-upc-scan"></i>
                        </span>

                        <input
                            type="text"
                            name="tag_uid"
                            class="form-control"
                            placeholder="Example: E200002B..."
                            maxlength="100"
                            value="<?= htmlspecialchars($tag_uid, ENT_QUOTES, 'UTF-8') ?>"
                            required
                        >

                    </div>

                    <small class="text-secondary">
                        Enter the unique identifier of the RFID tag.
                    </small>

                </div>


                <!-- Asset Selection -->
                <div class="col-md-6">

                    <label class="form-label fw-semibold">
                        Select Asset <span class="text-danger">*</span>
                    </label>

                    <div class="input-group">

                        <span class="input-group-text bg-white">
                            <i class="bi bi-box-seam"></i>
                        </span>

                        <select
                            name="asset_id"
                            class="form-select"
                            required
                            <?= count($assets) === 0 ? 'disabled' : '' ?>
                        >

                            <option value="">
                                -- Select an Asset --
                            </option>

                            <?php foreach ($assets as $asset): ?>

                                <option
                                    value="<?= htmlspecialchars($asset['id'], ENT_QUOTES, 'UTF-8') ?>"
                                    <?= $selectedAssetId === $asset['id'] ? 'selected' : '' ?>
                                >
                                    <?= htmlspecialchars(
                                        ($asset['asset_code'] ?? '') . ' - ' .
                                        ($asset['asset_name'] ?? '')
                                    ) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <small class="text-secondary">
                        Only assets without an assigned RFID tag are displayed.
                    </small>

                </div>

            </div>


            <!-- Information Panel -->
            <div class="alert alert-light border mt-4 mb-4">

                <div class="d-flex gap-2">

                    <i class="bi bi-info-circle text-primary fs-5"></i>

                    <div>

                        <strong>Important Information</strong>

                        <p class="mb-0 mt-1 text-secondary">
                            Each asset can have one RFID tag assigned.
                            Newly registered or reassigned RFID tags will
                            automatically receive Active status.
                        </p>

                    </div>

                </div>

            </div>


            <?php if (count($assets) === 0): ?>

                <div class="alert alert-warning">
                    <i class="bi bi-exclamation-circle me-2"></i>
                    No available assets. All registered assets may already
                    have RFID cards assigned.
                    Please add an asset or unassign an existing RFID tag first.
                </div>

            <?php endif; ?>


            <!-- Form Buttons -->
            <div class="d-flex justify-content-end gap-2 border-top pt-4">

                <a href="rfid_cards.php" class="btn btn-outline-secondary">
                    <i class="bi bi-x-lg me-1"></i>
                    Cancel
                </a>

                <button
                    type="submit"
                    class="btn btn-primary"
                    <?= count($assets) === 0 ? 'disabled' : '' ?>
                >
                    <i class="bi bi-check-lg me-1"></i>
                    Register RFID Tag
                </button>

            </div>

        </form>

    </div>

</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
