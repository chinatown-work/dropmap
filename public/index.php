<?php
/**
 * Homepage + short-link router.
 * Local uses nginx (no .htaccess). Unknown paths fall through to this file.
 */
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = '/' . trim($path, '/');
if ($path === '/') $path = '/';

if (preg_match('#^/d/([a-z0-9]+)$#', $path, $m)) {
  $_GET['_t'] = $m[1];
  require __DIR__ . '/d.php';
  exit;
}
if (preg_match('#^/s/([A-Za-z0-9\-]+)$#', $path, $m)) {
  $_GET['_c'] = $m[1];
  require __DIR__ . '/s.php';
  exit;
}
if (preg_match('#^/a/([a-f0-9]+)$#', $path, $m)) {
  $_GET['t'] = $m[1];
  require __DIR__ . '/a.php';
  exit;
}

header('Content-Type: text/html; charset=utf-8');
readfile(__DIR__ . '/index.html');
