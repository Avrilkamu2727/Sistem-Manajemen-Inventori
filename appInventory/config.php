<?php
// Basic application configuration
return [
    'db' => [
        // Adjust these for your local MariaDB
        'host' => '127.0.0.1',
        'port' => 3306,
        'database' => 'app_inventory',
        'username' => 'root',
        'password' => '',
        'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
    ],
    'app' => [
        'name' => 'Inventory App',
        'base_url' => '/appInventory', // update if your folder name differs
        'timezone' => 'Asia/Jakarta',
    ],
];
?>

