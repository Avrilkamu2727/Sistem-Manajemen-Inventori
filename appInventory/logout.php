<?php
require_once __DIR__ . '/auth.php';

// Simple logging function
function logActivity($user, $action, $details = '') {
    $logFile = __DIR__ . '/logs/activity.log';
    $logDir = dirname($logFile);
    
    // Create logs directory if it doesn't exist
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }
    
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
    $logEntry = [
        'id' => time() . rand(1000, 9999), // Simple ID generation
        'user' => $user,
        'action' => $action,
        'details' => $details,
        'ip_address' => $ip_address,
        'created_at' => date('Y-m-d H:i:s')
    ];
    
    $logLine = json_encode($logEntry) . "\n";
    file_put_contents($logFile, $logLine, FILE_APPEND | LOCK_EX);
}

// Get current user before logout
$current_user = current_user();
$username = $current_user ? $current_user['username'] : 'Unknown';

// Log logout activity
logActivity($username, 'logout', 'User logged out');

logout();
header('Location: login.php');
exit;
?>

