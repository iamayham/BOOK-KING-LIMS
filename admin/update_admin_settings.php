<?php
session_start();
$pdo = require '../database/db_connection.php';
require_once dirname(__DIR__) . '/helpers/admin_password.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: admin-login.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $currentPassword = (string) ($_POST['currentPassword'] ?? '');
    $newPassword = (string) ($_POST['newPassword'] ?? '');
    
    try {
        // Get admin's current password
        $stmt = $pdo->prepare("SELECT password FROM admin WHERE admin_id = ?");
        $stmt->execute([$_SESSION['admin_id']]);
        $admin = $stmt->fetch();

        if (strlen($newPassword) < 8) {
            $_SESSION['update_error'] = "New password must be at least 8 characters.";
        } elseif ($admin && bk_admin_password_matches($currentPassword, (string) $admin['password'])) {
            // Update password
            $stmt = $pdo->prepare("UPDATE admin SET password = ? WHERE admin_id = ?");
            $stmt->execute([bk_admin_password_for_storage($pdo, $newPassword), $_SESSION['admin_id']]);
            
            $_SESSION['update_success'] = "Password updated successfully!";
        } else {
            $_SESSION['update_error'] = "Current password is incorrect.";
        }
    } catch (PDOException $e) {
        $_SESSION['update_error'] = "An error occurred while updating the password.";
        error_log($e->getMessage());
    }
    
    header('Location: admin-settings.php');
    exit();
}
?>