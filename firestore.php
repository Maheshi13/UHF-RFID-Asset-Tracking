
<?php

date_default_timezone_set('Asia/Colombo');
require_once __DIR__ . '/vendor/autoload.php';

use Google\Cloud\Firestore\FirestoreClient;

$projectId = 'slt-rfid-asset-tracking';

$credentialsPath = 'C:/xampp/firebase-credentials/slt-rfid-asset-tracking-firebase-adminsdk-fbsvc-a93af05233.json';

// Check whether the credentials file exists
if (!file_exists($credentialsPath)) {
    die('Error: Firebase credentials file not found. Check the file path.');
}

// Tell Google Cloud where to find the credentials
putenv('GOOGLE_APPLICATION_CREDENTIALS=' . $credentialsPath);

try {
   $firestore = new FirestoreClient([
    'projectId' => $projectId,
    'transport' => 'rest'
]);
} catch (Throwable $e) {
    die('Firestore connection error: ' . $e->getMessage());
}
