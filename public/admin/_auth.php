<?php
/**
 * Shared admin helpers. No login gate — this console is open on a self-hosted install.
 */
if (!defined('CW_BOOTSTRAPPED')) {
  require_once __DIR__ . '/../bootstrap.php';
}

if (!function_exists('h')) {
  function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('esc')) {
  function esc($conn, $s) { return mysqli_real_escape_string($conn, (string)$s); }
}

$site = cw_site_url();
