<?php
// WiFi Guardian — Override API
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/lib.php';
requireLoginAPI();

header('Content-Type: application/json');
$action = isset($_GET['action']) ? $_GET['action'] : 'list';

switch ($action) {
    case 'list':
        $active_only = isset($_GET['active']) && $_GET['active'] === '1';
        $overrides = $active_only ? getActiveOverrides() : getAllOverrides();
        jsonResponse(array('overrides' => $overrides));
        break;

    case 'create':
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

    case 'quick_block':
        // Instant block/unblock
        $input = json_decode(file_get_contents('php://input'), true);
        $device_id = isset($input['device_id']) ? (int)$input['device_id'] : 0;
        $act = isset($input['action']) ? $input['action'] : '';

        if (!$device_id || !in_array($act, array('block', 'unblock'))) {
            jsonResponse(array('error' => 'device_id and action required'), 400);
        }

        $device = getDevice($device_id);
        if (!$device) jsonResponse(array('error' => 'Device not found'), 404);

        if ($act === 'unblock') {
            // Delete any active block overrides for this device
            $active = getActiveOverrides();
            $deleted = 0;
            foreach ($active as $o) {
                if ((int)$o['device_id'] === $device_id && $o['action'] === 'block') {
                    deleteOverride($o['id']);
                    $deleted++;
                }
            }
            // Mark device as unblocked
            updateDeviceBlocked($device_id, false);
            if ($deleted > 0) {
                addLog($device_id, $device['name'], 'unblock', 'manual', 'Deblocage rapide');
                jsonResponse(array('ok' => true, 'deleted_overrides' => $deleted));
            }
            // No block override — device is blocked by curfew, create unblock override
            $now = new DateTime();
            $until = new DateTime();
            $until->setTime(7, 0, 0);
            if ($until <= $now) $until->modify('+1 day');
            $id = createOverride($device_id, 'unblock', $until->format('Y-m-d H:i:s'), 'Deblocage rapide');
            jsonResponse(array('ok' => true, 'id' => $id, 'until' => $until->format('Y-m-d H:i:s')));
        }

        // Block: create override until next 7am
        $now = new DateTime();
        $until = new DateTime();
        $until->setTime(7, 0, 0);
        if ($until <= $now) $until->modify('+1 day');

        updateDeviceBlocked($device_id, true);
        $id = createOverride($device_id, $act, $until->format('Y-m-d H:i:s'), 'Blocage rapide');
        jsonResponse(array('ok' => true, 'id' => $id, 'until' => $until->format('Y-m-d H:i:s')));
        break;

    case 'delete':
        $input = json_decode(file_get_contents('php://input'), true);
        $id = isset($input['id']) ? (int)$input['id'] : 0;
        if (!$id) jsonResponse(array('error' => 'id required'), 400);
        deleteOverride($id);
        jsonResponse(array('ok' => true));
        break;

    default:
        jsonResponse(array('error' => 'Unknown action'), 400);
}
