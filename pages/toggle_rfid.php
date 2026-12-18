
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

    // Get current RFID card status
    $card = $snapshot->data();

    $currentStatus = $card['status'] ?? 'Active';

    // Change Active to Inactive or Inactive to Active
    $newStatus = ($currentStatus === 'Active') ? 'Inactive' : 'Active';

    // Update status in Firestore
    $cardRef->update([
        [
            'path' => 'status',
            'value' => $newStatus
        ]
    ]);

    // Return to RFID Card Management
    header("Location: rfid_cards.php");
    exit;

} catch (Throwable $e) {

    die("Unable to update RFID status: " . htmlspecialchars($e->getMessage()));

}

?>
