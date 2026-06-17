<?php
// WiFi Guardian — Devices API
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/lib.php';
requireLoginAPI();

header('Content-Type: application/json');
$action = isset($_GET['action']) ? $_GET['action'] : 'list';

switch ($action) {
    case 'list':
        $filters = array();
        if (!empty($_GET['profile'])) $filters['profile'] = $_GET['profile'];
        if (!empty($_GET['search'])) $filters['search'] = $_GET['search'];
        $devices = getDevices($filters);

        // Enrich with effective status
        $rules = getActiveRules();
        $overrides = getActiveOverrides();
        $cutoff = date('Y-m-d H:i:s', time() - 30 * 86400);

        $recent = array();
        $stale = array();
        foreach ($devices as &$d) {
            $status = getDeviceEffectiveStatus($d, $rules, $overrides);
            $d['effective_status'] = $status;
            $d['is_blocked'] = (int)$d['is_blocked'];
            $d['is_online'] = $d['last_seen'] && strtotime($d['last_seen']) > time() - 300 ? true : false;
            $d['is_stale'] = !$d['last_seen'] || $d['last_seen'] < $cutoff ? true : false;

            if ($d['is_stale']) {
                $stale[] = $d;
            } else {
                $recent[] = $d;
            }
        }
        jsonResponse(array('devices' => $recent, 'stale' => $stale));
        break;

    case 'get':
        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        $device = getDevice($id);
        if (!$device) jsonResponse(array('error' => 'Device not found'), 404);
        jsonResponse(array('device' => $device));
        break;

    case 'set_profile':
        $input = json_decode(file_get_contents('php://input'), true);
        $id = isset($input['id']) ? (int)$input['id'] : 0;
        $profile = isset($input['profile']) ? $input['profile'] : '';

        $device = getDevice($id);
        if (!$device) jsonResponse(array('error' => 'Device not found'), 404);

        if (!updateDeviceProfile($id, $profile)) {
            jsonResponse(array('error' => 'Invalid profile'), 400);
        }

        addLog($id, $device['name'], 'sync', 'manual', "Profile changed to $profile");
        jsonResponse(array('ok' => true));
        break;

    case 'bulk_ignore':
        // Set all stale devices to profile 'ignore'
        $cutoff = date('Y-m-d H:i:s', time() - 30 * 86400);
        $stmt = getDB()->prepare("UPDATE wifiguardian_devices SET profile = 'ignore' WHERE (last_seen IS NULL OR last_seen < ?) AND profile = 'autre'");
        $stmt->execute(array($cutoff));
        $count = $stmt->rowCount();
        addLog(null, '', 'sync', 'manual', "Bulk ignored $count stale devices");
        jsonResponse(array('ok' => true, 'ignored' => $count));
        break;

    case 'rename':
        $input = json_decode(file_get_contents('php://input'), true);
        $id = isset($input['id']) ? (int)$input['id'] : 0;
        $name = isset($input['name']) ? trim($input['name']) : '';

        $device = getDevice($id);
        if (!$device) jsonResponse(array('error' => 'Device not found'), 404);

        $stmt = getDB()->prepare('UPDATE wifiguardian_devices SET name = ? WHERE id = ?');
        $stmt->execute(array($name, $id));
        jsonResponse(array('ok' => true));
        break;

    case 'set_type':
        $input = json_decode(file_get_contents('php://input'), true);
        $id = isset($input['id']) ? (int)$input['id'] : 0;
        $type = isset($input['device_type']) ? trim($input['device_type']) : '';

        $device = getDevice($id);
        if (!$device) jsonResponse(array('error' => 'Device not found'), 404);

        $stmt = getDB()->prepare('UPDATE wifiguardian_devices SET device_type = ? WHERE id = ?');
        $stmt->execute(array($type, $id));
        jsonResponse(array('ok' => true));
        break;

    default:
        jsonResponse(array('error' => 'Unknown action'), 400);
}
