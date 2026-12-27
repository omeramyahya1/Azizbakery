<?php
// One-off server check for the Aziz Bakery menu. Delete this file after reading it.
header('Content-Type: text/plain; charset=utf-8');
$ok = function ($c) { return $c ? 'OK' : 'MISSING'; };
$dir = __DIR__ . '/private';
echo "PHP version:        " . PHP_VERSION . (version_compare(PHP_VERSION, '7.4', '>=') ? "  OK\n" : "  TOO OLD (need 7.4+, change it in cPanel > Select PHP Version)\n");
echo "json:               " . $ok(function_exists('json_encode')) . "\n";
echo "sessions:           " . $ok(function_exists('session_start')) . "\n";
echo "password_hash:      " . $ok(function_exists('password_hash')) . "\n";
echo "mbstring:           " . (function_exists('mb_substr') ? 'OK' : 'missing (optional)') . "\n";
echo "private/ writable:  " . $ok(is_dir($dir) && is_writable($dir)) . "\n";
echo "\nAlso open /private/menu.default.json — it must show an error page (403/404), not the menu data.\n";
