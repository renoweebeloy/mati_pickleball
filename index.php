<?php
session_start();
$role = $_SESSION['role'] ?? 'guest';
if ($role === 'admin') {
    header("Location: admin_dashboard.php");
    exit();
}
if ($role === 'owner') {
    header("Location: owner_dashboard.php");
    exit();
}
header("Location: player_portal.php");
exit();
?>
