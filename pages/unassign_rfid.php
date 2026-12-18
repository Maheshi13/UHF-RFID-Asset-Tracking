
<?php

require_once __DIR__ . '/../firestore.php';

// Get Firestore document ID from URL
$id = $_GET['id'] ?? '';

if ($id === '' || !preg_match('/^[a-zA-Z0-9_-]+$/', $id)) {
    die("Invalid RFID ID");
}

try {

    // Get the RFID card document
    $cardRef = $firestore->collection('rfid_cards')->document($id);

    $snapshot = $cardRef->snapshot();

    if (!$snapshot->exists()) {
        die("RFID card not found.");
    }

    // Remove the asset assignment
    $cardRef->update([
        [
            'path' => 'asset_id',
            'value' => null
        ]
    ]);

    // Return to RFID Card Management
    header("Location: rfid_cards.php");
    exit;

} catch (Throwable $e) {

    die("Unable to unassign RFID card: " . htmlspecialchars($e->getMessage()));

}

?>
