<?php
// WiFi Guardian — Rules API
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/lib.php';
requireLoginAPI();

header('Content-Type: application/json');
$action = isset($_GET['action']) ? $_GET['action'] : 'list';

switch ($action) {
    case 'list':
        jsonResponse(array('rules' => getRules()));
        break;

    case 'create':
        $input = json_decode(file_get_contents('php://input'), true);
        if (empty($input['block_start']) || empty($input['block_end'])) {
            jsonResponse(array('error' => 'block_start and block_end required'), 400);
        }
        $id = createRule($input);
        addLog(null, '', 'sync', 'manual', "Rule created: {$input['block_start']}-{$input['block_end']}");
        jsonResponse(array('ok' => true, 'id' => $id));
        break;

    case 'update':
        $input = json_decode(file_get_contents('php://input'), true);
        $id = isset($input['id']) ? (int)$input['id'] : 0;
        if (!$id) jsonResponse(array('error' => 'id required'), 400);
        updateRule($id, $input);
        jsonResponse(array('ok' => true));
        break;

    case 'toggle':
        $input = json_decode(file_get_contents('php://input'), true);
        $id = isset($input['id']) ? (int)$input['id'] : 0;
        if (!$id) jsonResponse(array('error' => 'id required'), 400);
        toggleRule($id);
        jsonResponse(array('ok' => true));
        break;

    case 'delete':
        $input = json_decode(file_get_contents('php://input'), true);
        $id = isset($input['id']) ? (int)$input['id'] : 0;
        if (!$id) jsonResponse(array('error' => 'id required'), 400);
        deleteRule($id);
        addLog(null, '', 'sync', 'manual', "Rule $id deleted");
        jsonResponse(array('ok' => true));
        break;

    default:
        jsonResponse(array('error' => 'Unknown action'), 400);
}
