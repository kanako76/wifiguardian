<?php
require_once __DIR__ . '/config.php';
header('Location: ' . (isLoggedIn() ? 'app.php' : 'login.php'));
exit;
