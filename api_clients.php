<?php
/**
 * API for Managing authorized client accounts (mp3_clients)
 * Uses mp3_clients table in LRNPH_OJT database
 */

session_start();

// Check if user is logged in (Host/IT Admin)
if (!isset($_SESSION['username'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

// Ensure database connection
require_once __DIR__ . '/conn/conn.php';

header('Content-Type: application/json');

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {
    case 'list':
        // Get all authorized clients from mp3_clients table
        $sql = "SELECT 
                    id,
                    username as BiometricsID,
                    device_name as fullname, 
                    created_at 
                FROM mp3_clients 
                ORDER BY created_at DESC";
        // Note: Using 'device_name' column as 'fullname' based on user request schema, 
        // OR if user meant the table structure is EXACTLY like mp3_authorized, 
        // then columns are BiometricsID and fullname.
        // User said: "Copy the logic on how the mp3_authorized is used... input biometricsID and system will automatically fill up the name"
        // And: "create a table... mp3_clients... same as mp3_authorized"
        // So I will assume columns are `BiometricsID` and `fullname`.
        // BUT my previous tool created `mp3_clients` with `username`, `password`, `device_name`.
        // The user CANCELED that tool.
        // So I must assume the table matches `mp3_authorized` columns: `BiometricsID`, `fullname`.
        
        $sql = "SELECT 
                    BiometricsID,
                    fullname
                FROM mp3_clients
                ORDER BY fullname";

        try {
            $stmt = $conn->query($sql);
            $users = $stmt->fetchAll();
            echo json_encode(['success' => true, 'users' => $users]);
        } catch (PDOException $e) {
            echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
        }
        break;

    case 'search':
        // Search for users from lrn_master_list
        $query = $_GET['q'] ?? '';

        if (strlen($query) < 2) {
            echo json_encode(['success' => true, 'users' => []]);
            exit();
        }

        $sql = "SELECT TOP 20
                    m.BiometricsID,
                    CONCAT(m.FirstName, ' ', ISNULL(m.MiddleName + ' ', ''), m.LastName) as fullname,
                    CASE WHEN c.BiometricsID IS NOT NULL THEN 1 ELSE 0 END as is_authorized
                FROM LRNPH_E.dbo.lrn_master_list m
                LEFT JOIN mp3_clients c ON m.BiometricsID COLLATE DATABASE_DEFAULT = c.BiometricsID COLLATE DATABASE_DEFAULT
                WHERE m.BiometricsID LIKE ? 
                   OR m.FirstName LIKE ?
                   OR m.LastName LIKE ?
                ORDER BY m.LastName, m.FirstName";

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
        // Add a user to mp3_clients list
        $biometricsId = $_POST['biometrics_id'] ?? '';

        if (empty($biometricsId)) {
            echo json_encode(['error' => 'BiometricsID is required']);
            exit();
        }

        // Get fullname from master list
        $checkSql = "SELECT BiometricsID, CONCAT(FirstName, ' ', ISNULL(MiddleName + ' ', ''), LastName) as fullname FROM LRNPH_E.dbo.lrn_master_list WHERE BiometricsID = ?";
        $checkStmt = $conn->prepare($checkSql);
        $checkStmt->execute([$biometricsId]);
        $userRow = $checkStmt->fetch();

        if (!$userRow) {
            echo json_encode(['error' => 'User not found in master list']);
            exit();
        }

        $fullname = $userRow['fullname'];

        // Check if already authorized
        $existsSql = "SELECT BiometricsID FROM mp3_clients WHERE BiometricsID = ?";
        $existsStmt = $conn->prepare($existsSql);
        $existsStmt->execute([$biometricsId]);

        if ($existsStmt->fetch()) {
            echo json_encode(['error' => 'Client is already authorized']);
            exit();
        }

        // Add to authorized list with fullname
        $sql = "INSERT INTO mp3_clients (BiometricsID, fullname) VALUES (?, ?)";

        try {
            $stmt = $conn->prepare($sql);
            $stmt->execute([$biometricsId, $fullname]);
            echo json_encode(['success' => true, 'message' => 'Client added successfully']);
        } catch (PDOException $e) {
            echo json_encode(['error' => 'Failed to add client: ' . $e->getMessage()]);
        }
        break;

    case 'remove':
        // Remove a user from mp3_clients list
        $biometricsId = $_POST['biometrics_id'] ?? '';

        if (empty($biometricsId)) {
            echo json_encode(['error' => 'BiometricsID is required']);
            exit();
        }

        $sql = "DELETE FROM mp3_clients WHERE BiometricsID = ?";

        try {
            $stmt = $conn->prepare($sql);
            $stmt->execute([$biometricsId]);

            if ($stmt->rowCount() > 0) {
                echo json_encode(['success' => true, 'message' => 'Client removed successfully']);
            } else {
                echo json_encode(['error' => 'Client not found in authorized list']);
            }
        } catch (PDOException $e) {
            echo json_encode(['error' => 'Failed to remove client: ' . $e->getMessage()]);
        }
        break;

    default:
        echo json_encode(['error' => 'Invalid action']);
        break;
}
?>
