<?php
/**
 * debug_connection.php
 * Use this to verify your Database and Session setup.
 */

require_once __DIR__ . '/connection/database.php';

echo "<h1>System Diagnostic</h1>";

// 1. Check DB Connection
if (isset($conn)) {
    echo "<p style='color:green'>✅ Database Connected Successfully.</p>";
} else {
    echo "<p style='color:red'>❌ Database Connection Variable (\$conn) is missing.</p>";
}

// 2. Check Tables
$tables = ['mp3_users', 'mp3_master_list', 'mp3_sessions', 'mp3_authorized', 'mp3_state', 'mp3_alarms', 'mp3_playlists'];
echo "<h2>Table Status Check:</h2><ul>";
foreach ($tables as $table) {
    try {
        $conn->query("SELECT 1 FROM $table LIMIT 1");
        echo "<li>✅ Table <b>$table</b> exists.</li>";
    } catch (Exception $e) {
        echo "<li style='color:red'>❌ Table <b>$table</b> is MISSING or inaccessible!</li>";
    }
}
echo "</ul>";

// 3. Check Admin User
try {
    $stmt = $conn->prepare("SELECT lu.username, ml.\"Department\" 
                            FROM mp3_users lu 
                            LEFT JOIN mp3_master_list ml ON lu.username = ml.\"BiometricsID\"
                            WHERE LOWER(lu.username) = 'admin'");
    $stmt->execute();
    $admin = $stmt->fetch();
    if ($admin) {
        echo "<p style='color:green'>✅ Admin user found in database.</p>";
        echo "<p>Department: <b>" . ($admin['Department'] ?? 'NULL!') . "</b></p>";
        if ($admin['Department'] !== 'Information Technology Department - LRN') {
            echo "<p style='color:orange'>⚠️ Warning: Admin department does not match 'Information Technology Department - LRN'. Login logic will fail.</p>";
        }
    } else {
        echo "<p style='color:red'>❌ Admin user ('admin') NOT found in mp3_users table.</p>";
    }
} catch (Exception $e) {
    echo "<p style='color:red'>❌ Error checking admin user: " . $e->getMessage() . "</p>";
}

// 4. Check Session Persistence
$_SESSION['debug_test'] = time();
echo "<h2>Session Check:</h2>";
echo "<p>Session ID: " . session_id() . "</p>";
echo "<p>Test Value Set: " . $_SESSION['debug_test'] . "</p>";
echo "<p>Refresh this page. If the Session ID changes every time, your <b>mp3_sessions</b> table or session configuration is broken.</p>";

echo "<hr><p><a href='/login.php'>Go to Login</a></p>";
?>
