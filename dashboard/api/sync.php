<?php
// WiFi Guardian — Sync API (for bridge)
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/lib.php';

header('Content-Type: application/json');
$action = isset($_GET['action']) ? $_GET['action'] : '';

// Dashboard status endpoint (no auth for AJAX polling)
if ($action === 'status') {
    requireLoginAPI();
    jsonResponse(getDashboardStats());
}

// All other actions require sync token
requireSyncToken();

switch ($action) {
    case 'get_rules':
        // Bridge fetches: enfant devices, rules, overrides
        $devices = getDevices(array('profile' => 'enfant'));
        $rules = getActiveRules();
        $overrides = getActiveOverrides();

        // Compute effective status for each enfant device
        $result = array();
        foreach ($devices as $d) {
            $status = getDeviceEffectiveStatus($d, $rules, $overrides);
            $result[] = array(
                'id' => $d['id'],
                'mac' => $d['mac'],
                'name' => $d['name'],
                'is_blocked' => (bool)$d['is_blocked'],
                'should_block' => $status['should_block'],
                'reason' => $status['reason'],
                'freebox_filter_id' => $d['freebox_filter_id']
            );
        }
        jsonResponse(array(
            'devices' => $result,
            'curfew_active' => isInCurfew($rules),
            'server_time' => date('Y-m-d H:i:s')
        ));
        break;

    case 'update_devices':
        // Bridge pushes discovered devices from Freebox
        $input = json_decode(file_get_contents('php://input'), true);
        $devices = isset($input['devices']) ? $input['devices'] : array();
        $count = 0;
        foreach ($devices as $dev) {
            if (empty($dev['mac'])) continue;
            upsertDevice($dev['mac'], array(
                'name' => isset($dev['name']) ? $dev['name'] : '',
                'vendor' => isset($dev['vendor']) ? $dev['vendor'] : '',
                'device_type' => isset($dev['device_type']) ? $dev['device_type'] : 'other',
                'last_seen' => array_key_exists('last_seen', $dev) ? $dev['last_seen'] : date('Y-m-d H:i:s')
            ));
            $count++;
        }
        addLog(null, '', 'sync', 'agent', "Synced $count devices from Freebox");
        jsonResponse(array('ok' => true, 'synced' => $count));
        break;

    case 'get_all_overrides':
        // Bridge fetches all active overrides (any profile)
        $overrides = getActiveOverrides();
        $result = array();
        foreach ($overrides as $o) {
            $device = getDevice($o['device_id']);
            $result[] = array(
                'id' => (int)$o['id'],
                'device_id' => (int)$o['device_id'],
                'mac' => $o['mac'],
                'device_name' => $o['device_name'],
                'profile' => $device ? $device['profile'] : 'autre',
                'action' => $o['action'],
                'until_datetime' => $o['until_datetime']
            );
        }
        jsonResponse(array('overrides' => $result));
        break;

    case 'create_override':
        // Bridge/API creates an override
        $input = json_decode(file_get_contents('php://input'), true);
        $device_id = isset($input['device_id']) ? (int)$input['device_id'] : 0;
        $act = isset($input['action']) ? $input['action'] : '';
        $until = isset($input['until']) ? $input['until'] : '';
        $reason = isset($input['reason']) ? trim($input['reason']) : '';

        if (!$device_id || !$act || !$until) {
            jsonResponse(array('error' => 'device_id, action, and until required'), 400);
        }

        $device = getDevice($device_id);
        if (!$device) jsonResponse(array('error' => 'Device not found'), 404);

        $id = createOverride($device_id, $act, $until, $reason);
        if (!$id) jsonResponse(array('error' => 'Invalid action'), 400);
        jsonResponse(array('ok' => true, 'id' => $id));
        break;

    case 'report_status':
        // Bridge reports block/unblock actions taken
        $input = json_decode(file_get_contents('php://input'), true);
        $actions = isset($input['actions']) ? $input['actions'] : array();
        foreach ($actions as $a) {
            $device_id = isset($a['device_id']) ? (int)$a['device_id'] : 0;
            $act = isset($a['action']) ? $a['action'] : '';
            $success = isset($a['success']) ? $a['success'] : false;

            if ($device_id && in_array($act, array('block', 'unblock'))) {
                if ($success) {
                    updateDeviceBlocked($device_id, ($act === 'block'));
                }
                $device = getDevice($device_id);
                $logAction = $success ? $act : 'error';
                $detail = $success ? "Freebox filter applied" : ("Failed: " . (isset($a['error']) ? $a['error'] : 'unknown'));
                addLog($device_id, $device ? $device['name'] : '', $logAction, 'agent', $detail);

                // Update freebox_filter_id if provided
                if ($success && isset($a['filter_id'])) {
                    $stmt = getDB()->prepare('UPDATE wifiguardian_devices SET freebox_filter_id = ? WHERE id = ?');
                    $stmt->execute(array((int)$a['filter_id'], $device_id));
                }
            }
        }
        jsonResponse(array('ok' => true));
        break;

    case 'update_online':
        // Bridge reports which MACs are currently online
        $input = json_decode(file_get_contents('php://input'), true);
        $macs = isset($input['macs']) ? $input['macs'] : array();
        $now = date('Y-m-d H:i:s');
        $db = getDB();
        $updated = 0;
        foreach ($macs as $mac) {
            $mac = strtoupper(trim($mac));
            if (!$mac) continue;
            $stmt = $db->prepare('UPDATE wifiguardian_devices SET last_seen = ? WHERE UPPER(mac) = ?');
            $stmt->execute(array($now, $mac));
            if ($stmt->rowCount() > 0) $updated++;
        }
        jsonResponse(array('ok' => true, 'updated' => $updated));
        break;

    default:
        jsonResponse(array('error' => 'Unknown action'), 400);
}
