<?php
// One-off server check for the Aziz Bakery menu. Delete this file after reading it.
header('Content-Type: text/plain; charset=utf-8');
$ok = function ($c) { return $c ? 'OK' : 'MISSING'; };
$dir = __DIR__ . '/private';
echo "PHP version:        " . PHP_VERSION . (version_compare(PHP_VERSION, '7.4', '>=') ? "  OK\n" : "  TOO OLD (need 7.4+, change it in Plesk > PHP Settings)\n");
echo "json:               " . $ok(function_exists('json_encode')) . "\n";
echo "sessions:           " . $ok(function_exists('session_start')) . "\n";
echo "password_hash:      " . $ok(function_exists('password_hash')) . "\n";
echo "mbstring:           " . (function_exists('mb_substr') ? 'OK' : 'missing (optional)') . "\n";
echo "private/ writable:  " . (is_dir($dir) && is_writable($dir) ? 'OK' : "NO  (Plesk > PHP Settings: use 'FPM application served by Apache/nginx' or 'FastCGI', not 'Apache module')") . "\n";
echo "Server:             " . ($_SERVER['SERVER_SOFTWARE'] ?? 'unknown') . "\n";
echo "PHP handler:        " . PHP_SAPI . "\n";
echo "\nNow open /private/menu.default.json in the browser. It must show an error page (403/404), not the menu data.\n";
