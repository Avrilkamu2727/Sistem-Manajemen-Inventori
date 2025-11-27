<?php
require __DIR__ . '/db.php';

// Temporary admin password reset script.
// Usage: visit /appInventory/reset_admin.php once, then DELETE this file immediately.

try {
    $newHash = password_hash('admin123', PASSWORD_BCRYPT);
    query('UPDATE users SET password_hash = ? WHERE username = ? AND is_active = 1', [$newHash, 'admin']);
    echo 'OK: admin password reset to admin123. Please delete reset_admin.php now.';
} catch (Throwable $e) {
    http_response_code(500);
    echo 'ERROR: ' . htmlspecialchars($e->getMessage());
}

exit;
?>


