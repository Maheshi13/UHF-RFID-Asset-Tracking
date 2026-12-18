
<?php

require_once __DIR__ . '/../firestore.php';

// Get Firestore document ID from URL
$id = $_GET['id'] ?? '';

if ($id === '' || !preg_match('/^[a-zA-Z0-9_-]+$/', $id)) {
    die("Invalid asset ID");
}

try {

    // Get the asset document
    $assetRef = $firestore->collection('assets')->document($id);
    $assetSnapshot = $assetRef->snapshot();

    if (!$assetSnapshot->exists()) {
        die("Asset not found.");
    }

    // Check whether an RFID card is assigned to this asset
    $assignedCards = $firestore->collection('rfid_cards')
        ->where('asset_id', '=', $id)
        ->documents();

    foreach ($assignedCards as $card) {
        if ($card->exists()) {
            die("Cannot delete this asset because an RFID card is assigned to it. Unassign the card first.");
        }
    }

    // Delete the asset from Firestore
    $assetRef->delete();

    // Return to Asset Management page
    header("Location: assets.php");
    exit;

} catch (Throwable $e) {
    die("Unable to delete asset: " . htmlspecialchars($e->getMessage()));
}

?>
