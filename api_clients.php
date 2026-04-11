<?php
/**
 * API for Managing authorized client accounts
 * Migrated to PostgreSQL (mp3_clients and mp3_master_list)
 */

require_once __DIR__ . '/connection/database.php';

// Check if user is logged in
if (!isset($_SESSION['username'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

header('Content-Type: application/json');

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {
    case 'list':
        $sql = "SELECT \"BiometricsID\", fullname FROM mp3_clients ORDER BY fullname";
        try {
            $stmt = $conn->query($sql);
            $users = $stmt->fetchAll();
            echo json_encode(['success' => true, 'users' => $users]);
        } catch (PDOException $e) {
            echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
        }
        break;

    case 'search':
        $query = $_GET['q'] ?? '';
        if (strlen($query) < 2) {
            echo json_encode(['success' => true, 'users' => []]);
            exit();
        }

        $sql = "SELECT 
                    m.\"BiometricsID\",
                    CONCAT(m.\"FirstName\", ' ', m.\"LastName\") as fullname,
                    CASE WHEN c.\"BiometricsID\" IS NOT NULL THEN 1 ELSE 0 END as is_authorized
                FROM mp3_master_list m
                LEFT JOIN mp3_clients c ON m.\"BiometricsID\" = c.\"BiometricsID\"
                WHERE m.\"BiometricsID\" ILIKE ? 
                   OR m.\"FirstName\" ILIKE ?
                   OR m.\"LastName\" ILIKE ?
                ORDER BY m.\"LastName\", m.\"FirstName\"
                LIMIT 20";

        $searchTerm = "%$query%";
        try {
            $stmt = $conn->prepare($sql);
            $stmt->execute([$searchTerm, $searchTerm, $searchTerm]);
            $users = $stmt->fetchAll();
            echo json_encode(['success' => true, 'users' => $users]);
        } catch (PDOException $e) {
            echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
        }
        break;

    case 'add':
        $biometricsId = $_POST['biometrics_id'] ?? '';
        if (empty($biometricsId)) {
            echo json_encode(['error' => 'BiometricsID is required']);
            exit();
        }

        $checkSql = "SELECT \"BiometricsID\", CONCAT(\"FirstName\", ' ', \"LastName\") as fullname FROM mp3_master_list WHERE \"BiometricsID\" = ?";
        $checkStmt = $conn->prepare($checkSql);
        $checkStmt->execute([$biometricsId]);
        $userRow = $checkStmt->fetch();

        if (!$userRow) {
            echo json_encode(['error' => 'User not found in master list']);
            exit();
        }

        $fullname = $userRow['fullname'];

        try {
            $sql = "INSERT INTO mp3_clients (\"BiometricsID\", fullname) VALUES (?, ?) ON CONFLICT DO NOTHING";
            $stmt = $conn->prepare($sql);
            $stmt->execute([$biometricsId, $fullname]);
            echo json_encode(['success' => true, 'message' => 'Client added successfully']);
        } catch (PDOException $e) {
            echo json_encode(['error' => 'Failed to add client: ' . $e->getMessage()]);
        }
        break;

    case 'remove':
        $biometricsId = $_POST['biometrics_id'] ?? '';
        $sql = "DELETE FROM mp3_clients WHERE \"BiometricsID\" = ?";
        try {
            $stmt = $conn->prepare($sql);
            $stmt->execute([$biometricsId]);
            echo json_encode(['success' => true, 'message' => 'Client removed successfully']);
        } catch (PDOException $e) {
            echo json_encode(['error' => 'Failed to remove client: ' . $e->getMessage()]);
        }
        break;

    default:
        echo json_encode(['error' => 'Invalid action']);
        break;
}
?>
