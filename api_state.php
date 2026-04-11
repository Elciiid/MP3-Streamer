<?php
/**
 * api_state.php
 * Migrated to PostgreSQL (Supabase)
 */

error_reporting(0);
ini_set('display_errors', 0);

header('Content-Type: application/json');

require_once __DIR__ . '/connection/database.php';

// --- 1. ALARM LOGIC (Moved to PostgreSQL) ---
function getAlarmEvent($conn) {
    try {
        $tz = new DateTimeZone('Asia/Manila');
        $nowObj = new DateTime('now', $tz);
        $today = $nowObj->format('Y-m-d');
        $hhmm = $nowObj->format('H:i');

        // Check if any enabled alarm matches the time and hasn't fired today
        $stmt = $conn->prepare("
            SELECT * FROM mp3_alarms 
            WHERE enabled = true 
            AND time = ? 
            AND (last_fired IS NULL OR last_fired != ?)
            LIMIT 1
        ");
        $stmt->execute([$hhmm, $today]);
        $slot = $stmt->fetch();

        if ($slot) {
            $eventId = 'a_' . uniqid();
            $event = [
                'id' => $eventId,
                'slot_id' => $slot['id'],
                'title' => $slot['title'],
                'file' => $slot['file'],
                'fired_at' => time()
            ];

            // Update slot and global last_event
            $conn->prepare("UPDATE mp3_alarms SET last_fired = ? WHERE id = ?")->execute([$today, $slot['id']]);
            
            // Update global state with the new event
            $stmt = $conn->prepare("
                UPDATE mp3_state 
                SET data = jsonb_set(data, '{last_event}', ?::jsonb) 
                WHERE key = 'alarms'
            ");
            $stmt->execute([json_encode($event)]);

            return $event;
        }

        // Return the last event if it fired within the last 45 seconds
        $stmt = $conn->query("SELECT data->'last_event' as last_event FROM mp3_state WHERE key = 'alarms'");
        $row = $stmt->fetch();
        $lastEvent = json_decode($row['last_event'] ?? 'null', true);
        
        if ($lastEvent && (time() - ($lastEvent['fired_at'] ?? 0) < 45)) {
            return $lastEvent;
        }

        return null;
    } catch (Exception $e) {
        return null;
    }
}

// --- 2. STATE HANDLING ---

function getFullState($conn) {
    $stmt = $conn->query("SELECT key, data FROM mp3_state WHERE key IN ('global', 'clients')");
    $state = ['global' => [], 'clients' => []];
    while ($row = $stmt->fetch()) {
        $state[$row['key']] = json_decode($row['data'], true);
    }
    return $state;
}

function updateState($conn, $key, $data) {
    $stmt = $conn->prepare("INSERT INTO mp3_state (key, data) VALUES (?, ?) ON CONFLICT (key) DO UPDATE SET data = EXCLUDED.data");
    $stmt->execute([$key, json_encode($data)]);
}

// GET REQUEST
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $clientId = $_GET['client_id'] ?? null;
    $clientName = $_GET['name'] ?? null;
    $clientDiff = $_GET['diff'] ?? null;

    $state = getFullState($conn);
    $alarmEvent = getAlarmEvent($conn);

    if ($clientId) {
        $clients = $state['clients'] ?? [];
        $c = $clients[$clientId] ?? null;
        $needsUpdate = false;

        if (!$c) {
            $c = array_merge($state['global'], [
                'name' => $clientName ?: "Device " . substr($clientId, 0, 4),
                'last_seen' => time(),
                'diff' => floatval($clientDiff),
                'volume' => 1
            ]);
            $needsUpdate = true;
        } else {
            if (time() - ($c['last_seen'] ?? 0) > 5) {
                $c['last_seen'] = time();
                $needsUpdate = true;
            }
            if ($clientName && ($c['name'] ?? '') !== $clientName) {
                $c['name'] = $clientName;
                $needsUpdate = true;
            }
            if ($clientDiff !== null && abs(($c['diff'] ?? 0) - floatval($clientDiff)) > 0.05) {
                $c['diff'] = floatval($clientDiff);
                $needsUpdate = true;
            }
        }

        if ($needsUpdate) {
            $clients[$clientId] = $c;
            updateState($conn, 'clients', $clients);
            $state['clients'] = $clients;
        }
    }

    // Cleanup stale clients
    $clients = $state['clients'] ?? [];
    $changed = false;
    foreach ($clients as $k => $c) {
        if (time() - ($c['last_seen'] ?? 0) > 15) {
            unset($clients[$k]);
            $changed = true;
        }
    }
    if ($changed) {
        updateState($conn, 'clients', $clients);
        $state['clients'] = $clients;
    }

    $response = ($clientId && isset($state['clients'][$clientId])) ? $state['clients'][$clientId] : $state;
    $response['alarm_event'] = $alarmEvent;
    $response['server_time'] = microtime(true);
    if (!isset($response['global'])) $response['global'] = $state['global'];
    
    echo json_encode($response);
    exit;
}

// POST REQUEST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $reqTrack = $_POST['track'] ?? null;
    $seekVal = $_POST['seek'] ?? null;
    $target = $_POST['target'] ?? 'global';
    $queueJson = $_POST['queue'] ?? null;

    $state = getFullState($conn);
    $now = microtime(true);

    $processUpdate = function (&$g) use ($action, $reqTrack, $seekVal, $now, $queueJson) {
        if ($queueJson) {
            $decoded = json_decode($queueJson, true);
            if (is_array($decoded)) $g['queue'] = $decoded;
        }

        if ($action === 'play_at') {
            if ($reqTrack) $g['track'] = $reqTrack;
            $g['queue_index'] = isset($_POST['index']) ? (int)$_POST['index'] : -1;
            $g['status'] = 'playing';
            $g['start_ts'] = $now - (float)$seekVal;
            $g['pause_seek'] = 0;
        } elseif ($action === 'play') {
            if ($reqTrack) {
                $g['track'] = $reqTrack;
                $g['start_ts'] = $now;
                $g['pause_seek'] = 0;
            } elseif ($g['status'] === 'paused') {
                $g['start_ts'] = $now - ($g['pause_seek'] ?? 0);
            }
            $g['status'] = 'playing';
        } elseif ($action === 'pause') {
            if ($g['status'] === 'playing') {
                $g['pause_seek'] = $now - $g['start_ts'];
                $g['status'] = 'paused';
            }
        } elseif ($action === 'stop') {
            $g['status'] = 'stopped';
            $g['start_ts'] = 0;
            $g['pause_seek'] = 0;
        } elseif ($action === 'volume') {
            $g['volume'] = floatval($_POST['volume'] ?? 1.0);
        } elseif ($action === 'track_finished') {
             if (!empty($g['queue'])) {
                $currentIdx = $g['queue_index'] ?? -1;
                $nextIdx = $currentIdx + 1;
                if ($nextIdx >= count($g['queue'])) $nextIdx = 0;
                $g['track'] = $g['queue'][$nextIdx];
                $g['queue_index'] = $nextIdx;
                $g['start_ts'] = $now;
                $g['status'] = 'playing';
            }
        }
    };

    if ($target === 'global') {
        $processUpdate($state['global']);
        foreach ($state['clients'] as &$c) {
            foreach (['track', 'status', 'start_ts', 'pause_seek'] as $k) $c[$k] = $state['global'][$k];
            if ($action === 'volume') $c['volume'] = $state['global']['volume'];
        }
        updateState($conn, 'global', $state['global']);
        updateState($conn, 'clients', $state['clients']);
    } elseif (isset($state['clients'][$target])) {
        $processUpdate($state['clients'][$target]);
        updateState($conn, 'clients', $state['clients']);
    }

    echo json_encode(['ok' => true]);
    exit;
}
?>