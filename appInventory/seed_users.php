<?php
require_once __DIR__ . '/db.php';

// Idempotent user seeding for admin/finance/storage with requested passwords

try {
    db()->beginTransaction();

    // Ensure roles exist
    $roleNames = ['Admin','Finance','Storage','Manager'];
    foreach ($roleNames as $rn) {
        query('INSERT IGNORE INTO roles(name) VALUES(?)', [$rn]);
    }

    $roles = query('SELECT id,name FROM roles')->fetchAll();
    $roleMap = [];
    foreach ($roles as $r) { $roleMap[$r['name']] = (int)$r['id']; }

    $users = [
        ['username'=>'admin', 'full_name'=>'Administrator', 'password'=>'admin123', 'role'=>'Admin'],
        ['username'=>'finance', 'full_name'=>'Finance User', 'password'=>'finance123', 'role'=>'Finance'],
        ['username'=>'storage', 'full_name'=>'Storage User', 'password'=>'storage123', 'role'=>'Storage'],
    ];

    foreach ($users as $u) {
        $hash = password_hash($u['password'], PASSWORD_BCRYPT);
        $roleId = $roleMap[$u['role']] ?? null;
        if (!$roleId) { throw new Exception('Missing role: '.$u['role']); }

        $existing = query('SELECT id FROM users WHERE username=?', [$u['username']])->fetch();
        if ($existing) {
            query('UPDATE users SET full_name=?, password_hash=?, role_id=?, is_active=1 WHERE id=?', [
                $u['full_name'], $hash, $roleId, (int)$existing['id']
            ]);
        } else {
            query('INSERT INTO users(username, full_name, password_hash, role_id, is_active) VALUES(?,?,?,?,1)', [
                $u['username'], $u['full_name'], $hash, $roleId
            ]);
        }
    }

    db()->commit();

    echo 'Users seeded successfully. You can now login as: admin/admin123, finance/finance123, storage/storage123';
} catch (Throwable $e) {
    if (db()->inTransaction()) { db()->rollBack(); }
    http_response_code(500);
    echo 'Seeding failed: ' . $e->getMessage();
}
?>

