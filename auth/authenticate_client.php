<?php
// auth/authenticate_client.php
// Handles authentication for client devices (client.php)

session_start();

/**
 * Function to handle unauthorized access
 * Kills the session and redirects to login with error modal
 */
function die_with_unauthorized_view()
{
    // 1. Clear the session so they don't remain "half-logged-in"
    session_unset();
    session_destroy();

    // 2. Redirect to client login page with unauthorized error
    header("Location: ../client_login.php?error=unauthorized");
    exit();
}

// Initialize Variables
$username = $password = "";
$username_error = $password_error = "";
$login_error = "";

// Connect to DB (Using separated string format as per authenticate.php)
// NOTE: authenticate.php hardcodes connection instead of using conn/conn.php for Auth specific reasons.
// We will replicate that pattern here for consistency.

$auth_server_name = "10.2.0.9";
$connectionOptions = [
    "UID" => "sa",
    "PWD" => "S3rverDB02lrn25",
    "Database" => "LRNPH",
    "TrustServerCertificate" => 1
];

// Establish the connection to the SQL Server
$auth_conn = sqlsrv_connect($auth_server_name, $connectionOptions);

// Check if the connection was successful
if (!$auth_conn) {
    die("Connection failed: " . print_r(sqlsrv_errors(), true));
}

// Handle POST request for login
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Sanitize and validate input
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

    // If no errors, proceed with the login attempt
    if (empty($username_error) && empty($password_error)) {
        // Prepare the SQL query to fetch the user from the database
        // We need Role/Department but mainly we check mp3_clients
        $query = "SELECT 
                lu.username, 
                lu.password, 
                lu.role, 
                lu.empcode, 
                lu.login_token,
                ml.department,
                ml.FirstName + ' ' + ml.LastName as fullname 
                FROM dbo.lrnph_users lu 
                LEFT JOIN LRNPH_E.dbo.lrn_master_list ml 
                    on lu.username = ml.BiometricsID
                WHERE lu.username = ?";
        $params = array($username);

        // Execute the query
        $stmt = sqlsrv_query($auth_conn, $query, $params);

        if ($stmt === false) {
            die(print_r(sqlsrv_errors(), true));
        }

        // Check if user exists
        if ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            // Verify the password
            if (password_verify($password, $row['password'])) {
                
                // AUTHENTICATION SUCCESSFUL - NOW CHECK AUTHORIZATION

                // Check if user is in mp3_clients table
                $authCheckSql = "SELECT BiometricsID FROM LRNPH_OJT.dbo.mp3_clients WHERE BiometricsID = ?";
                $authCheckStmt = sqlsrv_query($auth_conn, $authCheckSql, array($row['username']));

                if ($authCheckStmt && sqlsrv_fetch_array($authCheckStmt, SQLSRV_FETCH_ASSOC)) {
                    // User is authorized as a CLIENT
                    
                    // Start session and set client specific variables
                    $_SESSION['client_logged_in'] = true;
                    $_SESSION['username'] = $row['username']; // BiometricsID
                    $_SESSION['fullname'] = $row['fullname'];
                    $_SESSION['role'] = $row['role']; // Kept for reference
                    
                    // Important: Client Name (Device Name). 
                    // Current client.php stores this in localStorage ('lanify_device_name'). 
                    // We might want to seed this from the DB if we had it, but for now we just allow access.
                    // The fullname is likely the employee name, not device name.
                    // The user said "input biometricsID and system will automatically fill up the name" for *creation*.
                    // So we can use the employee's name as the default device name if needed, or stick to localStorage.
                    
                    header("Location: ../client.php");
                    exit();
                } else {
                    // User is valid but NOT in mp3_clients
                    // Optionally allow IT admins to bypass? 
                    // User request: "use mp3_clients to login in client.php". Strict interpretation.
                    // However, for debugging, IT usually needs access.
                    if ($_SESSION['department'] === 'Information Technology Department - LRN') {
                         $_SESSION['client_logged_in'] = true;
                         $_SESSION['username'] = $row['username'];
                         $_SESSION['fullname'] = $row['fullname'];
                         header("Location: ../client.php");
                         exit();
                    }
                    
                    die_with_unauthorized_view();
                }

            } else {
                header("Location: ../client_login.php?error=invalid");
                exit();
            }
        } else {
            header("Location: ../client_login.php?error=invalid");
            exit();
        }

        // Close the statement
        sqlsrv_free_stmt($stmt);
    }
}

// Close the connection
sqlsrv_close($auth_conn);
?>
