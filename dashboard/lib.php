<?php
// WiFi Guardian — Business Logic
require_once __DIR__ . '/config.php';

// ==================== DEVICES ====================

function getDevices($filters = array()) {
    $db = getDB();
    $where = array('1=1');
    $params = array();

    if (!empty($filters['profile'])) {
        $where[] = 'profile = ?';
        $params[] = $filters['profile'];
    }
    if (!empty($filters['is_blocked'])) {
        $where[] = 'is_blocked = ?';
        $params[] = (int)$filters['is_blocked'];
    }
    if (!empty($filters['search'])) {
        $where[] = '(name LIKE ? OR mac LIKE ? OR vendor LIKE ?)';
        $s = '%' . $filters['search'] . '%';
        $params[] = $s;
        $params[] = $s;
        $params[] = $s;
    }

    $sql = 'SELECT * FROM wifiguardian_devices WHERE ' . implode(' AND ', $where) . ' ORDER BY profile ASC, name ASC';
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function getDevice($id) {
    $stmt = getDB()->prepare('SELECT * FROM wifiguardian_devices WHERE id = ?');
    $stmt->execute(array($id));
    return $stmt->fetch();
}

function getDeviceByMac($mac) {
    $stmt = getDB()->prepare('SELECT * FROM wifiguardian_devices WHERE mac = ?');
    $stmt->execute(array(strtoupper($mac)));
    return $stmt->fetch();
}

function upsertDevice($mac, $data) {
    $mac = strtoupper(trim($mac));
    $existing = getDeviceByMac($mac);

    if ($existing) {
        $fields = array();
        $params = array();
        foreach (array('vendor', 'device_type', 'freebox_filter_id') as $f) {
            if (isset($data[$f])) {
                $fields[] = "$f = ?";
                $params[] = $data[$f];
            }
        }
        // Only update name if device has no name yet
        if (isset($data['name']) && $data['name'] !== '' && ($existing['name'] === '' || $existing['name'] === null)) {
            $fields[] = "name = ?";
            $params[] = $data['name'];
        }
        // last_seen: update if key exists (even NULL to mark inactive)
        $setLastSeen = array_key_exists('last_seen', $data);
        if ($setLastSeen) {
            $fields[] = "last_seen = ?";
            $params[] = $data['last_seen']; // may be null
        }
        if (empty($fields)) return $existing['id'];
        $params[] = $mac;
        $stmt = getDB()->prepare('UPDATE wifiguardian_devices SET ' . implode(', ', $fields) . ' WHERE mac = ?');
        // Bind params, handling NULLs explicitly
        foreach ($params as $i => $val) {
            if ($val === null) {
                $stmt->bindValue($i + 1, null, PDO::PARAM_NULL);
            } else {
                $stmt->bindValue($i + 1, $val);
            }
        }
        $stmt->execute();
        return $existing['id'];
    } else {
        $stmt = getDB()->prepare('INSERT INTO wifiguardian_devices (mac, name, vendor, device_type, last_seen) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute(array(
            $mac,
            isset($data['name']) ? $data['name'] : '',
            isset($data['vendor']) ? $data['vendor'] : '',
            isset($data['device_type']) ? $data['device_type'] : 'other',
            isset($data['last_seen']) ? $data['last_seen'] : date('Y-m-d H:i:s')
        ));
        return getDB()->lastInsertId();
    }
}

function updateDeviceProfile($id, $profile) {
    $valid = array('parent', 'enfant', 'autre', 'ignore');
    if (!in_array($profile, $valid)) return false;
    $stmt = getDB()->prepare('UPDATE wifiguardian_devices SET profile = ? WHERE id = ?');
    $stmt->execute(array($profile, $id));
    return true;
}

function updateDeviceBlocked($id, $blocked) {
    $stmt = getDB()->prepare('UPDATE wifiguardian_devices SET is_blocked = ? WHERE id = ?');
    $stmt->execute(array($blocked ? 1 : 0, $id));
}

// ==================== RULES ====================

function getRules() {
    $stmt = getDB()->query('SELECT * FROM wifiguardian_rules ORDER BY day_of_week ASC, block_start ASC');
    return $stmt->fetchAll();
}

function getActiveRules() {
    $stmt = getDB()->query('SELECT * FROM wifiguardian_rules WHERE is_active = 1');
    return $stmt->fetchAll();
}

function createRule($data) {
    $stmt = getDB()->prepare('INSERT INTO wifiguardian_rules (profile, day_of_week, block_start, block_end, is_active) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute(array(
        'enfant',
        isset($data['day_of_week']) ? $data['day_of_week'] : 'all',
        $data['block_start'],
        $data['block_end'],
        isset($data['is_active']) ? (int)$data['is_active'] : 1
    ));
    return getDB()->lastInsertId();
}

function updateRule($id, $data) {
    $fields = array();
    $params = array();
    foreach (array('day_of_week', 'block_start', 'block_end', 'is_active') as $f) {
        if (isset($data[$f])) {
            $fields[] = "$f = ?";
            $params[] = $data[$f];
        }
    }
    if (empty($fields)) return false;
    $params[] = $id;
    $stmt = getDB()->prepare('UPDATE wifiguardian_rules SET ' . implode(', ', $fields) . ' WHERE id = ?');
    $stmt->execute($params);
    return true;
}

function deleteRule($id) {
    $stmt = getDB()->prepare('DELETE FROM wifiguardian_rules WHERE id = ?');
    $stmt->execute(array($id));
}

function toggleRule($id) {
    $stmt = getDB()->prepare('UPDATE wifiguardian_rules SET is_active = 1 - is_active WHERE id = ?');
    $stmt->execute(array($id));
}

// ==================== OVERRIDES ====================

function getActiveOverrides() {
    $stmt = getDB()->prepare('SELECT o.*, d.name as device_name, d.mac FROM wifiguardian_overrides o JOIN wifiguardian_devices d ON o.device_id = d.id WHERE o.until_datetime > NOW() ORDER BY o.until_datetime ASC');
    $stmt->execute();
    return $stmt->fetchAll();
}

function getAllOverrides($limit = 50) {
    $stmt = getDB()->prepare('SELECT o.*, d.name as device_name, d.mac FROM wifiguardian_overrides o JOIN wifiguardian_devices d ON o.device_id = d.id ORDER BY o.created_at DESC LIMIT ?');
    $stmt->bindValue(1, (int)$limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function createOverride($device_id, $action, $until, $reason = '') {
    $valid_actions = array('block', 'unblock');
    if (!in_array($action, $valid_actions)) return false;

    // Remove existing active overrides for this device
    $stmt = getDB()->prepare('DELETE FROM wifiguardian_overrides WHERE device_id = ? AND until_datetime > NOW()');
    $stmt->execute(array($device_id));

    $stmt = getDB()->prepare('INSERT INTO wifiguardian_overrides (device_id, action, until_datetime, reason) VALUES (?, ?, ?, ?)');
    $stmt->execute(array($device_id, $action, $until, $reason));

    $device = getDevice($device_id);
    addLog($device_id, isset($device['name']) ? $device['name'] : '', 'override', 'manual', "$action until $until" . ($reason ? " ($reason)" : ''));

    return getDB()->lastInsertId();
}

function deleteOverride($id) {
    $stmt = getDB()->prepare('DELETE FROM wifiguardian_overrides WHERE id = ?');
    $stmt->execute(array($id));
}

// ==================== CURFEW LOGIC ====================

function isInCurfew($rules = null) {
    if ($rules === null) $rules = getActiveRules();
    $now = new DateTime();
    $currentTime = $now->format('H:i:s');
    $currentDay = strtolower($now->format('D'));

    foreach ($rules as $rule) {
        $dayMatch = ($rule['day_of_week'] === 'all' || $rule['day_of_week'] === $currentDay);
        if (!$dayMatch) continue;

        $start = $rule['block_start'];
        $end = $rule['block_end'];

        // Handle overnight rules (e.g. 21:00 -> 07:00)
        if ($start > $end) {
            if ($currentTime >= $start || $currentTime < $end) return true;
        } else {
            if ($currentTime >= $start && $currentTime < $end) return true;
        }
    }
    return false;
}

function getDeviceEffectiveStatus($device, $rules = null, $overrides = null) {
    if ($overrides === null) $overrides = getActiveOverrides();

    // Check for active override on this device
    foreach ($overrides as $o) {
        if ($o['device_id'] == $device['id']) {
            return array(
                'should_block' => ($o['action'] === 'block'),
                'reason' => 'override',
                'override' => $o
            );
        }
    }

    // Ignored/parent devices are never auto-blocked
    if ($device['profile'] === 'parent' || $device['profile'] === 'ignore') {
        return array('should_block' => false, 'reason' => 'profile');
    }

    // "autre" devices are not auto-blocked either
    if ($device['profile'] === 'autre') {
        return array('should_block' => false, 'reason' => 'profile');
    }

    // Enfant: check curfew rules
    if ($device['profile'] === 'enfant') {
        $blocked = isInCurfew($rules);
        return array('should_block' => $blocked, 'reason' => $blocked ? 'curfew' : 'allowed');
    }

    return array('should_block' => false, 'reason' => 'default');
}

function getNextTransition($rules = null) {
    if ($rules === null) $rules = getActiveRules();
    $now = new DateTime();
    $currentTime = $now->format('H:i:s');
    $inCurfew = isInCurfew($rules);

    $closest = null;

    foreach ($rules as $rule) {
        if (!$rule['is_active']) continue;

        if ($inCurfew) {
            // Next event = unblock (end time)
            $target = $rule['block_end'];
        } else {
            // Next event = block (start time)
            $target = $rule['block_start'];
        }

        $targetDT = new DateTime($now->format('Y-m-d') . ' ' . $target);
        if ($targetDT <= $now) {
            $targetDT->modify('+1 day');
        }

        if ($closest === null || $targetDT < $closest) {
            $closest = $targetDT;
        }
    }

    if ($closest === null) return null;

    $diff = $now->diff($closest);
    return array(
        'datetime' => $closest->format('Y-m-d H:i'),
        'action' => $inCurfew ? 'unblock' : 'block',
        'in_seconds' => ($closest->getTimestamp() - $now->getTimestamp()),
        'human' => ($diff->h > 0 ? $diff->h . 'h' : '') . $diff->i . 'min'
    );
}

// ==================== LOGS ====================

function addLog($device_id, $device_name, $action, $source, $detail = '') {
    $stmt = getDB()->prepare('INSERT INTO wifiguardian_logs (device_id, device_name, action, source, detail) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute(array($device_id, $device_name, $action, $source, $detail));
}

function getLogs($filters = array(), $limit = 100, $offset = 0) {
    $where = array('1=1');
    $params = array();

    if (!empty($filters['device_id'])) {
        $where[] = 'device_id = ?';
        $params[] = (int)$filters['device_id'];
    }
    if (!empty($filters['action'])) {
        $where[] = 'action = ?';
        $params[] = $filters['action'];
    }
    if (!empty($filters['date_from'])) {
        $where[] = 'created_at >= ?';
        $params[] = $filters['date_from'];
    }
    if (!empty($filters['date_to'])) {
        $where[] = 'created_at <= ?';
        $params[] = $filters['date_to'] . ' 23:59:59';
    }

    $sql = 'SELECT * FROM wifiguardian_logs WHERE ' . implode(' AND ', $where) . ' ORDER BY created_at DESC LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset;
    $stmt = getDB()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function getLogCount($filters = array()) {
    $where = array('1=1');
    $params = array();
    if (!empty($filters['device_id'])) {
        $where[] = 'device_id = ?';
        $params[] = (int)$filters['device_id'];
    }
    if (!empty($filters['action'])) {
        $where[] = 'action = ?';
        $params[] = $filters['action'];
    }
    $sql = 'SELECT COUNT(*) as cnt FROM wifiguardian_logs WHERE ' . implode(' AND ', $where);
    $stmt = getDB()->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return (int)$row['cnt'];
}

// ==================== DASHBOARD STATS ====================

function getDashboardStats() {
    $db = getDB();

    $devices = $db->query("SELECT COUNT(*) as total, SUM(profile='enfant') as enfants, SUM(is_blocked=1) as blocked, SUM(last_seen > DATE_SUB(NOW(), INTERVAL 5 MINUTE)) as online FROM wifiguardian_devices WHERE profile != 'ignore'")->fetch();

    $rules = getActiveRules();
    $curfew = isInCurfew($rules);
    $next = getNextTransition($rules);
    $overrides = getActiveOverrides();

    $recentLogs = getLogs(array(), 5);

    return array(
        'total_devices' => (int)$devices['total'],
        'enfant_devices' => (int)$devices['enfants'],
        'blocked_devices' => (int)$devices['blocked'],
        'online_devices' => (int)$devices['online'],
        'curfew_active' => $curfew,
        'next_transition' => $next,
        'active_overrides' => count($overrides),
        'recent_logs' => $recentLogs,
        'server_time' => date('H:i:s')
    );
}
