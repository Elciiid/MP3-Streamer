<?php
/**
 * api_playlists.php
 * Migrated to PostgreSQL (mp3_playlists table)
 */

header('Content-Type: application/json');
require_once __DIR__ . '/connection/database.php';

// GET: Fetch all playlists
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $stmt = $conn->query("SELECT name, songs FROM mp3_playlists ORDER BY name ASC");
        $playlists = [];
        while ($row = $stmt->fetch()) {
            $playlists[$row['name']] = json_decode($row['songs'], true);
        }
        echo json_encode($playlists);
    } catch (PDOException $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// POST: Modify Playlists
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $action = $data['action'] ?? '';

    try {
        if ($action === 'save') {
            $name = $data['name'] ?? '';
            $songs = $data['songs'] ?? [];
            if ($name && !empty($songs)) {
                $stmt = $conn->prepare("INSERT INTO mp3_playlists (name, songs) VALUES (?, ?) ON CONFLICT (name) DO UPDATE SET songs = EXCLUDED.songs");
                $stmt->execute([$name, json_encode($songs)]);
                echo json_encode(['ok' => true]);
            }
        } 
        elseif ($action === 'add_tracks') {
            $name = $data['name'] ?? '';
            $songsToAdd = $data['songs'] ?? [];
            
            $stmt = $conn->prepare("SELECT songs FROM mp3_playlists WHERE name = ?");
            $stmt->execute([$name]);
            $row = $stmt->fetch();
            
            if ($row) {
                $existing = json_decode($row['songs'], true);
                $merged = array_values(array_unique(array_merge($existing, $songsToAdd)));
                sort($merged);
                
                $stmt = $conn->prepare("UPDATE mp3_playlists SET songs = ? WHERE name = ?");
                $stmt->execute([json_encode($merged), $name]);
                echo json_encode(['ok' => true]);
            } else {
                throw new Exception("Playlist not found");
            }
        }
        elseif ($action === 'remove_track') {
            $name = $data['name'] ?? '';
            $track = $data['track'] ?? '';
            
            $stmt = $conn->prepare("SELECT songs FROM mp3_playlists WHERE name = ?");
            $stmt->execute([$name]);
            $row = $stmt->fetch();
            
            if ($row) {
                $songs = json_decode($row['songs'], true);
                $songs = array_values(array_filter($songs, fn($t) => $t !== $track));
                
                $stmt = $conn->prepare("UPDATE mp3_playlists SET songs = ? WHERE name = ?");
                $stmt->execute([json_encode($songs), $name]);
                echo json_encode(['ok' => true]);
            } else {
                throw new Exception("Playlist not found");
            }
        }
        elseif ($action === 'delete') {
            $name = $data['name'] ?? '';
            $stmt = $conn->prepare("DELETE FROM mp3_playlists WHERE name = ?");
            $stmt->execute([$name]);
            echo json_encode(['ok' => true]);
        }
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}
?>