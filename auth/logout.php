<?php
require_once __DIR__ . '/../connection/database.php';

session_unset();
session_destroy();

header("Location: /login.php");
exit();
?>