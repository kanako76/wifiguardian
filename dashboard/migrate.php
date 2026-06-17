<?php
// WiFi Guardian — Database Migration
require_once __DIR__ . '/config.php';

$db = getDB();

$queries = array(
    "CREATE TABLE IF NOT EXISTS wifiguardian_devices (
        id INT AUTO_INCREMENT PRIMARY KEY,
        mac VARCHAR(17) NOT NULL UNIQUE,
        name VARCHAR(100) DEFAULT '',
        vendor VARCHAR(100) DEFAULT '',
        device_type VARCHAR(50) DEFAULT 'other',
        profile ENUM('parent', 'enfant', 'autre', 'ignore') DEFAULT 'autre',
        is_blocked TINYINT DEFAULT 0,
        last_seen DATETIME,
        freebox_filter_id INT DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS wifiguardian_rules (
        id INT AUTO_INCREMENT PRIMARY KEY,
        profile ENUM('enfant') DEFAULT 'enfant',
        day_of_week VARCHAR(20) DEFAULT 'all',
        block_start TIME NOT NULL DEFAULT '21:00:00',
        block_end TIME NOT NULL DEFAULT '07:00:00',
        is_active TINYINT DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS wifiguardian_overrides (
        id INT AUTO_INCREMENT PRIMARY KEY,
        device_id INT,
        action ENUM('block', 'unblock') NOT NULL,
        until_datetime DATETIME NOT NULL,
        reason VARCHAR(200) DEFAULT '',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (device_id) REFERENCES wifiguardian_devices(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS wifiguardian_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        device_id INT,
        device_name VARCHAR(100),
        action ENUM('block', 'unblock', 'sync', 'override', 'error') NOT NULL,
        source ENUM('auto', 'manual', 'agent') DEFAULT 'auto',
        detail TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS wifiguardian_config (
        key_name VARCHAR(50) PRIMARY KEY,
        value TEXT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    // Default rule: block enfants 21h-07h every day
    "INSERT IGNORE INTO wifiguardian_rules (profile, day_of_week, block_start, block_end, is_active)
     VALUES ('enfant', 'all', '21:00:00', '07:00:00', 1)"
);

$results = array();
foreach ($queries as $i => $sql) {
    try {
        $db->exec($sql);
        $results[] = "Query $i: OK";
    } catch (PDOException $e) {
        $results[] = "Query $i: ERROR - " . $e->getMessage();
    }
}

header('Content-Type: text/plain');
echo "WiFi Guardian — Migration\n";
echo str_repeat('=', 40) . "\n";
echo implode("\n", $results) . "\n";
echo "\nDone.\n";
