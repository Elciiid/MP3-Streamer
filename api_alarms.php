<?php
/**
 * api_alarms.php
 * Migrated to PostgreSQL (mp3_alarms table)
 */

error_reporting(0);
ini_set('display_errors', 0);

header('Content-Type: application/json');

require_once __DIR__ . '/connection/database.php';

// Helper for allowed files
function isAllowedChime($filename) {
    if (!$filename) return false;
    if (strpos($filename, '..') !== false) return false;
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    return in_array($ext, ['mp3','wav','ogg','m4a'], true);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $stmt = $conn->query("SELECT * FROM mp3_alarms ORDER BY time ASC");
        $slots = $stmt->fetchAll();
        
        $stmt = $conn->query("SELECT data->'last_event' as last_event FROM mp3_state WHERE key = 'alarms'");
        $row = $stmt->fetch();
        $lastEvent = json_decode($row['last_event'] ?? 'null', true);
        
        echo json_encode(['slots' => $slots, 'last_event' => $lastEvent]);
    } catch (PDOException $e) {
        echo json_encode(['slots' => [], 'last_event' => null, 'error' => $e->getMessage()]);
    }
    exit;
}

// POST Requests
$body = json_decode(file_get_contents('php://input'), true);
if (!is_array($body)) $body = [];
$action = $body['action'] ?? '';

try {
    if ($action === 'create') {
        $time  = trim((string)($body['time'] ?? ''));
        $title = trim((string)($body['title'] ?? ''));
        $file  = trim((string)($body['file'] ?? ''));

        if (!preg_match('/^\d{2}:\d{2}$/', $time)) throw new Exception("Invalid time");
        if ($title === '' || !$file) throw new Exception("Invalid data");
        if (!isAllowedChime($file)) throw new Exception("Disallowed file type");

        $stmt = $conn->prepare("INSERT INTO mp3_alarms (id, time, title, file, enabled) VALUES (?, ?, ?, ?, true)");
        $stmt->execute(['slot_' . uniqid(), $time, $title, $file]);
        echo json_encode(['ok' => true]);
    }
    elseif ($action === 'delete') {
        $id = (string)($body['id'] ?? '');
        $stmt = $conn->prepare("DELETE FROM mp3_alarms WHERE id = ?");
        $stmt->execute([$id]);
        echo json_encode(['ok' => true]);
    }
    elseif ($action === 'toggle') {
        $id = (string)($body['id'] ?? '');
        $stmt = $conn->prepare("UPDATE mp3_alarms SET enabled = NOT enabled WHERE id = ?");
        $stmt->execute([$id]);
        echo json_encode(['ok' => true]);
    }
    elseif ($action === 'fire') {
        $id = (string)($body['id'] ?? '');
        $stmt = $conn->prepare("SELECT * FROM mp3_alarms WHERE id = ?");
        $stmt->execute([$id]);
        $slot = $stmt->fetch();
        
        if ($slot) {
            $event = [
                'id' => 'evt_' . uniqid(),
                'slot_id' => $slot['id'],
                'title' => $slot['title'],
                'file' => $slot['file'],
                'fired_at' => time()
            ];
            
            $stmt = $conn->prepare("UPDATE mp3_state SET data = jsonb_set(data, '{last_event}', ?::jsonb) WHERE key = 'alarms'");
            $stmt->execute([json_encode($event)]);
        }
        echo json_encode(['ok' => true]);
    }
} catch (Exception $e) {
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
?>