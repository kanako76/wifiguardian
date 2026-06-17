<?php
// WiFi Guardian — Secrets
// Copy this file outside your webroot and update config.php to point to it.
// Example: /private/.wifiguardian_secrets.php

define('WG_DB_HOST', 'YOUR_DB_HOST');       // e.g. 127.0.0.1
define('WG_DB_NAME', 'YOUR_DB_NAME');       // e.g. wifiguardian
define('WG_DB_USER', 'YOUR_DB_USER');
define('WG_DB_PASS', 'YOUR_DB_PASSWORD');

define('WG_ADMIN_USER', 'admin');
define('WG_ADMIN_PASS_HASH', password_hash('CHANGE_ME', PASSWORD_DEFAULT));

// Token used by the bridge to authenticate against the sync API
define('WG_SYNC_TOKEN', 'GENERATE_A_RANDOM_TOKEN_HERE');
