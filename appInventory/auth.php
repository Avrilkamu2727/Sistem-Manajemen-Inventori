<?php
require_once __DIR__ . '/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function login(string $username, string $password): bool {
    $user = query('SELECT u.*, r.name AS role_name FROM users u LEFT JOIN roles r ON r.id = u.role_id WHERE username = ? AND is_active = 1', [$username])->fetch();
    if (!$user) return false;
    if (!password_verify($password, $user['password_hash'])) return false;
    $_SESSION['user'] = [
        'id' => $user['id'],
        'username' => $user['username'],
        'role_id' => $user['role_id'],
        'role' => $user['role_name'],
        'name' => $user['full_name'],
    ];
    log_activity($user['id'], 'login', 'User logged in');
    return true;
}

function logout(): void {
    if (isset($_SESSION['user']['id'])) {
        log_activity($_SESSION['user']['id'], 'logout', 'User logged out');
    }
    $_SESSION = [];
    session_destroy();
}

function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}

function require_login(): void {
    if (!current_user()) {
        // Redirect using absolute base URL so it works from nested dirs (e.g., storage/, finance/)
        $cfg = get_config();
        $base = rtrim($cfg['app']['base_url'], '/');
        header('Location: ' . $base . '/login.php');
        exit;
    }
}

function require_roles(array $roles): void {
    $user = current_user();
    // Normalize to case-insensitive comparison for robustness
    $allowed = array_map('strtolower', $roles);
    $userRole = $user['role'] ?? '';
    if (!$user || !in_array(strtolower($userRole), $allowed, true)) {
        // Friendly redirect instead of raw 403 text
        $cfg = get_config();
        $base = rtrim($cfg['app']['base_url'], '/');
        header('Location: ' . $base . '/index.php');
        exit;
    }
}

function log_activity(int $userId, string $action, string $details = ''): void {
    query('INSERT INTO activity_logs(user_id, action, details, created_at) VALUES(?,?,?,?)', [
        $userId, $action, $details, now()
    ]);
}
?>

