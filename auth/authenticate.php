<?php
require_once __DIR__ . '/../connection/database.php';

/**
 * Function to handle unauthorized access
 */
function die_with_unauthorized_view()
{
    session_unset();
    session_destroy();
    header("Location: /login.php?error=unauthorized");
    exit();
}

$username = $password = "";
$username_error = $password_error = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (empty($_POST["username"])) {
        $username_error = "Username is required";
    } else {
        $username = $_POST["username"];
    }

    if (empty($_POST["password"])) {
        $password_error = "Password is required";
    } else {
        $password = $_POST["password"];
    }

    if (empty($username_error) && empty($password_error)) {
        // Query PostgreSQL using PDO
        $query = "SELECT 
                lu.username, 
                lu.password, 
                lu.role, 
                lu.empcode, 
                ml.\"Department\" as department,
                CONCAT(ml.\"FirstName\", ' ', ml.\"LastName\") as fullname 
                FROM mp3_users lu 
                LEFT JOIN mp3_master_list ml 
                    on lu.username = ml.\"BiometricsID\"
                WHERE LOWER(lu.username) = LOWER(?)";
        
        try {
            $stmt = $conn->prepare($query);
            $stmt->execute([$username]);
            $row = $stmt->fetch();

            if ($row) {
                if (password_verify($password, $row['password'])) {
                    $_SESSION['username'] = $row['username'];
                    $_SESSION['fullname'] = $row['fullname'] ?? $row['username'];
                    $_SESSION['role'] = $row['role'];
                    $_SESSION['empcode'] = $row['empcode'];
                    $_SESSION['department'] = $row['department'];

                    // IT department has full access
                    if ($_SESSION['department'] === 'Information Technology Department - LRN') {
                        header("Location: /host.php");
                        exit();
                    } else {
                        // Check if user is in mp3_authorized table (migrated to mp3_authorized in Supabase)
                        $authCheckSql = "SELECT \"BiometricsID\" FROM mp3_authorized WHERE \"BiometricsID\" = ?";
                        $authCheckStmt = $conn->prepare($authCheckSql);
                        $authCheckStmt->execute([$row['username']]);

                        if ($authCheckStmt->fetch()) {
                            header("Location: /host.php");
                            exit();
                        } else {
                            die_with_unauthorized_view();
                        }
                    }
                } else {
                    header("Location: /login.php?error=invalid");
                    exit();
                }
            } else {
                header("Location: /login.php?error=invalid");
                exit();
            }
        } catch (PDOException $e) {
            error_log("Auth Error: " . $e->getMessage());
            header("Location: /login.php?error=db");
            exit();
        }
    }
}
?>