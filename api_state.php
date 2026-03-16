<?php
// api_state.php
// Updated for Server-Side DJ Logic + Remote Restart

error_reporting(0);
ini_set('display_errors', 0);

header('Content-Type: application/json');
$stateFile = __DIR__ . '/state.json';
$alarmsFile = __DIR__ . '/alarms.json';

// --- 1. ALARM LOGIC (Optimized) ---
function checkAlarms($alarmsFile)
{
    if (!file_exists($alarmsFile))
        return ['event' => null, 'trigger_pause' => false];

    // OPTIMIZATION: Try Shared Lock First (Read-Only)
    $fp = fopen($alarmsFile, 'r');
    $needWrite = false;
    $alarms = ['slots' => [], 'last_event' => null];
    
    // Time check setup
    try {
        $tz = new DateTimeZone('Asia/Singapore');
    } catch (Exception $e) {
        $tz = new DateTimeZone('UTC');
    }
    $nowObj = new DateTime('now', $tz);
    $today = $nowObj->format('Y-m-d');
    $hhmm = $nowObj->format('H:i');

    clearstatcache(true, $alarmsFile);
    if ($fp && flock($fp, LOCK_SH)) {
        $content = stream_get_contents($fp);
        $alarms = json_decode($content, true) ?? ['slots' => [], 'last_event' => null];
        
        foreach (($alarms['slots'] ?? []) as $s) {
            if (empty($s['enabled'])) continue;
            // Check if alarm matches time and Has NOT fired today
            if (($s['time'] ?? '') === $hhmm && ($s['last_fired'] ?? null) !== $today) {
                $needWrite = true;
                break;
            }
        }
        flock($fp, LOCK_UN);
        fclose($fp);
    } else {
        if ($fp) fclose($fp);
        // If read failed, assume we might need to check with write lock (fallback)
        $needWrite = true; 
    }

    // If no alarm needs firing, just return the event if valid
    if (!$needWrite) {
        $eventResult = null;
        if (isset($alarms['last_event']) && (time() - ($alarms['last_event']['fired_at'] ?? 0) < 45))
            $eventResult = $alarms['last_event'];
        return ['event' => $eventResult, 'trigger_pause' => false];
    }

    // SLOW PATH: Acquire Exclusive Lock to Write/Fire Alarm
    clearstatcache(true, $alarmsFile);
    $fp = fopen($alarmsFile, 'c+');
    if (!$fp)
        return ['event' => null, 'trigger_pause' => false];
    $eventResult = null;
    $shouldPause = false;
    $attempts = 0;
    $maxAttempts = 5;
    $gotLock = false;

    do {
        if (flock($fp, LOCK_EX | LOCK_NB)) {
            $gotLock = true;
            break;
        }
        $attempts++;
        usleep(mt_rand(10000, 50000));
    } while ($attempts < $maxAttempts);

    if ($gotLock) {
        rewind($fp); // Ensure we read from start
        $content = stream_get_contents($fp);
        $alarms = json_decode($content, true) ?? ['slots' => [], 'last_event' => null];
        
        // Re-check inside lock
        $changed = false;
        if (is_array($alarms['slots'])) {
            foreach ($alarms['slots'] as &$s) {
                if (empty($s['enabled']))
                    continue;
                if (($s['time'] ?? '') === $hhmm && ($s['last_fired'] ?? null) !== $today) {
                    $alarms['last_event'] = ['id' => uniqid('a_'), 'slot_id' => $s['id'], 'title' => $s['title'], 'file' => $s['file'], 'fired_at' => time()];
                    $s['last_fired'] = $today;
                    $changed = true;
                    $shouldPause = true;
                }
            }
        }
        if (isset($alarms['last_event']) && (time() - ($alarms['last_event']['fired_at'] ?? 0) < 45))
            $eventResult = $alarms['last_event'];
        
        if ($changed) {
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($alarms, JSON_PRETTY_PRINT));
            fflush($fp);
        }
        flock($fp, LOCK_UN);
    }
    fclose($fp);
    return ['event' => $eventResult, 'trigger_pause' => $shouldPause];
}
$alarmCheck = checkAlarms($alarmsFile);
$alarmEvent = $alarmCheck['event'];

// --- 2. STATE HANDLING ---
// Helper for Read-Only State Access
function readStateOnly($file) {
    if (!file_exists($file)) return ['global' => [], 'clients' => []];
    clearstatcache(true, $file);
    $fp = fopen($file, 'r');
    $data = ['global' => [], 'clients' => []];
    if ($fp && flock($fp, LOCK_SH)) {
        $content = stream_get_contents($fp);
        $data = json_decode($content, true) ?? ['global' => [], 'clients' => []];
        flock($fp, LOCK_UN);
        fclose($fp);
    }
    return $data;
}

function withStateLock($file, callable $callback)
{
    clearstatcache(true, $file);
    $fp = fopen($file, 'c+');
    if (!$fp)
        return $callback([]);
    $attempts = 0;
    $maxAttempts = 5;
    $gotLock = false;

    do {
        if (flock($fp, LOCK_EX | LOCK_NB)) {
            $gotLock = true;
            break;
        }
        $attempts++;
        usleep(mt_rand(10000, 50000)); // Wait 10ms - 50ms
    } while ($attempts < $maxAttempts);

    if ($gotLock) {
        $content = stream_get_contents($fp);
        $data = json_decode($content, true);

        // Fail-safe: if json is corrupted, DON'T use defaults immediately if we know it should have content
        if (!is_array($data) || !isset($data['global'])) {
             $data = ['global' => [], 'clients' => []];
        }

        // Ensure Default State includes QUEUE and QUEUE_INDEX
        $defaults = ['track' => '', 'status' => 'stopped', 'start_ts' => 0, 'pause_seek' => 0, 'volume' => 1, 'queue' => [], 'queue_index' => -1];
        foreach ($defaults as $k => $v) {
            if (!isset($data['global'][$k]))
                $data['global'][$k] = $v;
        }

        $newData = $callback($data);

        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($newData, JSON_PRETTY_PRINT));
        fflush($fp);
        flock($fp, LOCK_UN);
    }
    fclose($fp);
    return $newData ?? [];
}

// GET REQUEST
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $clientId = $_GET['client_id'] ?? null;
    $clientName = $_GET['name'] ?? null;
    $clientDiff = $_GET['diff'] ?? null;

    // OPTIMIZATION: Read state first to see if we need to write
    $state = readStateOnly($stateFile);
    $needsWrite = false;

    if ($clientId) {
        $c = $state['clients'][$clientId] ?? null;
        if (!$c) {
            $needsWrite = true; // New client
        } else {
            // Check Last Seen - only update if > 5 seconds
            if (time() - ($c['last_seen'] ?? 0) > 5) $needsWrite = true;
            
            // Check Name change
            $currentName = $c['name'] ?? '';
            $targetName = $clientName ?: "Device " . substr($clientId, 0, 4);
            if ($currentName !== $targetName) $needsWrite = true;

            // Check Diff change - only if significant (> 0.05) or not set
            $oldDiff = $c['diff'] ?? 0.0;
            $newDiff = floatval($clientDiff);
            if (abs($oldDiff - $newDiff) > 0.05) $needsWrite = true;
            
            // Sync check (track empty?) - Logic from withStateLock
            if (empty($c['track'])) $needsWrite = true; 
        }
    }

    // Cleanup check
    foreach (($state['clients'] ?? []) as $k => $c) {
        if (time() - ($c['last_seen'] ?? 0) > 15) {
            $needsWrite = true;
            break;
        }
    }

    if ($needsWrite) {
        // Fallback to original Exclusive Lock logic to perform updates
        $state = withStateLock($stateFile, function ($d) use ($clientId, $clientName, $clientDiff) {
            if ($clientId) {
                $isNew = !isset($d['clients'][$clientId]);
                
                // Only update last_seen if needed or new (logic covers this naturally via overwrites)
                // But we must ensure we don't spam-write if we entered block for other reasons. 
                // However, once we are here, we might as well update everything to be fresh.
                $d['clients'][$clientId]['last_seen'] = time();
                
                if ($clientName)
                    $d['clients'][$clientId]['name'] = $clientName;
                elseif (!isset($d['clients'][$clientId]['name']))
                    $d['clients'][$clientId]['name'] = "Device " . substr($clientId, 0, 4);
                
                if ($clientDiff !== null)
                    $d['clients'][$clientId]['diff'] = floatval($clientDiff);
    
                // Sync new clients immediately
                if ($isNew || empty($d['clients'][$clientId]['track'])) {
                    foreach (['track', 'status', 'start_ts', 'pause_seek'] as $k)
                        $d['clients'][$clientId][$k] = $d['global'][$k];
                    // New devices always start at MAX volume
                    $d['clients'][$clientId]['volume'] = 1;
                }
            }
            foreach (($d['clients'] ?? []) as $k => $c) {
                if (time() - ($c['last_seen'] ?? 0) > 15)
                    unset($d['clients'][$k]);
            }
            return $d;
        });
    }

    // Return response
    $response = ($clientId && isset($state['clients'][$clientId])) ? $state['clients'][$clientId] : $state;
    // ensure alarm_event is attached
    $response['alarm_event'] = $alarmEvent; 
    $response['server_time'] = microtime(true);
    if (!isset($response['global']))
        $response['global'] = $state['global'];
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

    withStateLock($stateFile, function ($state) use ($action, $reqTrack, $seekVal, $target, $queueJson) {
        $now = microtime(true);

        $updateObj = function (&$g) use ($action, $reqTrack, $seekVal, $now, $queueJson) {
            // --- NEW: Handle Queue Updates ---
            if ($queueJson) {
                $decoded = json_decode($queueJson, true);
                if (is_array($decoded))
                    $g['queue'] = $decoded;
            }

            if ($action === 'play_at') {
                if ($reqTrack)
                    $g['track'] = $reqTrack;
                // Update Index
                $g['queue_index'] = isset($_POST['index']) ? (int)$_POST['index'] : -1;
                // If index not sent, try to find it (fallback)
                if ($g['queue_index'] === -1 && !empty($g['queue'])) {
                     $found = array_search($reqTrack, $g['queue']);
                     if ($found !== false) $g['queue_index'] = $found;
                }

                $g['status'] = 'playing';
                $g['start_ts'] = $now - (float) $seekVal;
                $g['pause_seek'] = 0;
            } elseif ($action === 'play') {
                // REDUNDANCY FILTER: If already playing, don't update start_ts (unless track changed)
                if (($g['status'] ?? '') === 'playing' && (!$reqTrack || $reqTrack === ($g['track'] ?? ''))) {
                    // Already in target state, skip write logic
                    return;
                }

                if ($reqTrack && $reqTrack !== ($g['track'] ?? '')) {
                    $g['track'] = $reqTrack;
                    $g['queue_index'] = isset($_POST['index']) ? (int)$_POST['index'] : -1;
                    if ($g['queue_index'] === -1 && !empty($g['queue'])) {
                         $found = array_search($reqTrack, $g['queue']);
                         if ($found !== false) $g['queue_index'] = $found;
                    }

                    $g['start_ts'] = $now;
                    $g['pause_seek'] = 0;
                } elseif (($g['status'] ?? '') === 'paused') {
                    $g['start_ts'] = $now - ($g['pause_seek'] ?? 0);
                } elseif (($g['status'] ?? '') === 'stopped') {
                    $g['start_ts'] = $now;
                }
                $g['status'] = 'playing';
            } elseif ($action === 'pause') {
                // REDUNDANCY FILTER: If already paused/stopped, nothing to do
                if (($g['status'] ?? '') !== 'playing') return;

                $g['pause_seek'] = $now - ($g['start_ts'] ?? $now);
                $g['status'] = 'paused';
            } elseif ($action === 'stop') {
                if (($g['status'] ?? '') === 'stopped') return;
                $g['status'] = 'stopped';
                $g['start_ts'] = 0;
                $g['pause_seek'] = 0;
            }
            // --- NEW: RESTART LOGIC ---
            elseif ($action === 'restart') {
                $g['restart_ts'] = $now;
            } elseif ($action === 'volume') {
                $g['volume'] = floatval($_POST['volume'] ?? 1.0);
            } elseif ($action === 'seek') {
                if ($seekVal !== null) {
                    $g['start_ts'] = $now - (float) $seekVal;
                    if (($g['status'] ?? '') === 'paused')
                        $g['pause_seek'] = (float) $seekVal;
                }
            }
            // --- CHANGED ---
            // If a client says "track_finished", Server advances the playlist
            elseif ($action === 'track_finished') {
                $reportedTrack = $reqTrack;
                $currentTrack = $g['track'] ?? '';

                // REDUNDANCY FILTER: Only skip if the reported track matches current
                // Also check if we have a valid index to trust
                if ($reportedTrack === $currentTrack && !empty($g['queue'])) {
                    $currentIdx = $g['queue_index'] ?? -1;
                    
                    // Fallback: If index is invalid but track matches, try search (legacy behavior)
                    if ($currentIdx === -1 || ($g['queue'][$currentIdx] ?? '') !== $currentTrack) {
                         $currentIdx = array_search($currentTrack, $g['queue']);
                    }

                    if ($currentIdx !== false && $currentIdx !== -1) {
                        $nextIdx = $currentIdx + 1;
                        // Loop Logic
                        if ($nextIdx >= count($g['queue'])) {
                            $nextIdx = 0;
                        }

                        $g['track'] = $g['queue'][$nextIdx];
                        $g['queue_index'] = $nextIdx;
                        $g['start_ts'] = $now;
                        $g['pause_seek'] = 0;
                        $g['status'] = 'playing';
                    }
                } else {
                    // Track already advanced or mismatched, ignore.
                    return; 
                }
            }
        };

        if ($target === 'global') {
            $oldStateStr = json_encode($state['global']);
            $updateObj($state['global']);
            $newStateStr = json_encode($state['global']);

            // If nothing actually changed, don't write to file and don't sync clients
            if ($oldStateStr === $newStateStr) return $state;

            // Sync clients to global
            foreach ($state['clients'] as &$c) {
                // Sync playback state
                $c['track'] = $state['global']['track'];
                $c['status'] = $state['global']['status'];
                $c['start_ts'] = $state['global']['start_ts'];
                $c['pause_seek'] = $state['global']['pause_seek'];

                // Only sync volume if explicitly requested
                if ($action === 'volume') {
                    $c['volume'] = $state['global']['volume'];
                }
            }
        } elseif (isset($state['clients'][$target])) {
            $updateObj($state['clients'][$target]);
        }
        return $state;
    });
    echo json_encode(['ok' => true]);
    exit;
}
?>