<?php
/**
 * api_upload.php
 * Refactored for PostgreSQL (mp3_playlists)
 * NOTE: Uploads will not persist on Vercel due to stateless filesystem.
 */

header('Content-Type: application/json');
require_once __DIR__ . '/connection/database.php';

$targetDir = __DIR__ . '/mp3/';

// Check if writable (Will fail on Vercel, useful for local dev)
if (!is_writable($targetDir) && !is_dir($targetDir)) {
    @mkdir($targetDir, 0777, true);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'error' => 'Invalid request method.']);
    exit;
}

if (!isset($_FILES['file'])) {
    echo json_encode(['ok' => false, 'error' => 'No file provided.']);
    exit;
}

$file = $_FILES['file'];
$fileName = preg_replace('/[^a-zA-Z0-9_\-\.\(\)\s]/', '', basename($file['name']));
$targetPath = $targetDir . $fileName;
$ext = strtolower(pathinfo($targetPath, PATHINFO_EXTENSION));

if ($ext !== 'mp3') {
    echo json_encode(['ok' => false, 'error' => 'Only .mp3 files are allowed.']);
    exit;
}

if ($file['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['ok' => false, 'error' => 'Upload error code: ' . $file['error']]);
    exit;
}

if (move_uploaded_file($file['tmp_name'], $targetPath)) {
    
    // Add to targeted playlist if provided
    $targetPlaylist = $_POST['target_playlist'] ?? '';
    if ($targetPlaylist && $targetPlaylist !== 'all') {
        try {
            $stmt = $conn->prepare("SELECT songs FROM mp3_playlists WHERE name = ?");
            $stmt->execute([$targetPlaylist]);
            $row = $stmt->fetch();
            
            if ($row) {
                $songs = json_decode($row['songs'], true) ?: [];
                if (!in_array($fileName, $songs)) {
                    $songs[] = $fileName;
                    sort($songs);
                    $stmt = $conn->prepare("UPDATE mp3_playlists SET songs = ? WHERE name = ?");
                    $stmt->execute([json_encode($songs), $targetPlaylist]);
                }
            }
        } catch (PDOException $e) {
            // Log error but don't fail the upload response
            error_log("Playlist update error: " . $e->getMessage());
        }
    }

    echo json_encode(['ok' => true, 'file' => $fileName]);
} else {
    echo json_encode(['ok' => false, 'error' => 'Failed to save file. Filesystem may be read-only on Vercel.']);
}
?>