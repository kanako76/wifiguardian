<?php
// WiFi Guardian — Logs API
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/lib.php';
requireLoginAPI();

header('Content-Type: application/json');

$filters = array();
if (!empty($_GET['device_id'])) $filters['device_id'] = (int)$_GET['device_id'];
if (!empty($_GET['action'])) $filters['action'] = $_GET['action'];
if (!empty($_GET['date_from'])) $filters['date_from'] = $_GET['date_from'];
if (!empty($_GET['date_to'])) $filters['date_to'] = $_GET['date_to'];

$limit = isset($_GET['limit']) ? min(500, max(1, (int)$_GET['limit'])) : 100;
$offset = isset($_GET['offset']) ? max(0, (int)$_GET['offset']) : 0;

$logs = getLogs($filters, $limit, $offset);
$total = getLogCount($filters);

jsonResponse(array('logs' => $logs, 'total' => $total));
