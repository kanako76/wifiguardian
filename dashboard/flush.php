<?php
if (function_exists('opcache_reset')) {
    opcache_reset();
    echo "OPcache reset OK\n";
} else {
    echo "OPcache not available\n";
}
