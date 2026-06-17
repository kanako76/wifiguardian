<?php
// WiFi Guardian — Configuration
session_start();

// Load secrets
$secrets_path = dirname(dirname(__DIR__)) . '/private/.wifiguardian_secrets.php';
if (!file_exists($secrets_path)) {
    die('Secrets file not found');
}
require_once $secrets_path;

// Database connection
function getDB() {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . WG_DB_HOST . ';dbname=' . WG_DB_NAME . ';charset=utf8mb4',
            WG_DB_USER,
            WG_DB_PASS,
            array(
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
            )
        );
    }
    return $pdo;
}

// Auth helpers
function isLoggedIn() {
    return isset($_SESSION['wg_user']) && $_SESSION['wg_user'] === WG_ADMIN_USER;
}

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit;
    }
}

function requireLoginAPI() {
    if (!isLoggedIn()) {
        http_response_code(401);
        echo json_encode(array('error' => 'Unauthorized'));
        exit;
    }
}

function requireSyncToken() {
    $headers = getallheaders();
    $auth = isset($headers['Authorization']) ? $headers['Authorization'] : '';
    if ($auth !== 'Bearer ' . WG_SYNC_TOKEN) {
        http_response_code(403);
        echo json_encode(array('error' => 'Invalid sync token'));
        exit;
    }
}

// JSON response helper
function jsonResponse($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// Get config value from DB
function getConfig($key, $default = null) {
    $stmt = getDB()->prepare('SELECT value FROM wifiguardian_config WHERE key_name = ?');
    $stmt->execute(array($key));
    $row = $stmt->fetch();
    return $row ? $row['value'] : $default;
}

// Set config value
function setConfig($key, $value) {
    $stmt = getDB()->prepare('INSERT INTO wifiguardian_config (key_name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = ?');
    $stmt->execute(array($key, $value, $value));
}
