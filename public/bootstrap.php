<?php
if (defined('CW_BOOTSTRAPPED')) return;
define('CW_BOOTSTRAPPED', true);

define('CW_PUBLIC', __DIR__);
define('CW_BASE',   dirname(__DIR__));
define('CW_CONN',   CW_BASE . '/config');
define('CW_ALGO',   CW_CONN . '/algo');

function env_early(string $key, string $default = ''): string {
  $g = getenv($key);
  if ($g !== false && $g !== '') return $g;
  return $default;
}

$host = $_SERVER['HTTP_HOST'] ?? '';
define('CW_IS_LOCAL',
  str_contains(CW_BASE, '/Local Sites/')
  || (bool)preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$|\.local$/i', $host)
  || strtolower(env_early('APP_ENV', '')) === 'local'
);

if (CW_IS_LOCAL) {
  ini_set('display_errors', '1');
  ini_set('display_startup_errors', '1');
  error_reporting(E_ALL);
  $ca = ini_get('openssl.cafile');
  if (!$ca || !is_readable($ca)) {
    foreach (['/etc/ssl/cert.pem', '/etc/ssl/certs/ca-certificates.crt'] as $fallback) {
      if (is_readable($fallback)) {
        ini_set('openssl.cafile', $fallback);
        ini_set('curl.cainfo', $fallback);
        break;
      }
    }
  }
} else {
  ini_set('display_errors', '0');
  error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
}

require_once CW_CONN . '/env_bootstrap.php';
require_once CW_CONN . '/database.php';

if (isset($conn) && $conn instanceof mysqli) {
  mysqli_set_charset($conn, 'utf8mb4');
}

function cw_curl_apply_ca($ch): void {
  $ca = ini_get('openssl.cafile');
  if ($ca && is_readable($ca)) return;
  foreach (['/etc/ssl/cert.pem', '/etc/ssl/certs/ca-certificates.crt'] as $fallback) {
    if (is_readable($fallback)) {
      curl_setopt($ch, CURLOPT_CAINFO, $fallback);
      return;
    }
  }
}

// Stream context for outbound HTTPS. Local's php.ini can point at a missing CA bundle,
// and changing openssl.cafile at runtime does not affect streams.
function cw_http_context(array $http) {
  $opts = ['http' => $http];
  if (CW_IS_LOCAL) {
    foreach (['/etc/ssl/cert.pem', '/etc/ssl/certs/ca-certificates.crt'] as $fallback) {
      if (is_readable($fallback)) {
        $opts['ssl'] = ['cafile' => $fallback];
        break;
      }
    }
  }
  return stream_context_create($opts);
}

function cw_normalize_uk_phone(string $raw): string {
  $raw = trim($raw);
  if ($raw === '') return '';
  if (preg_match('/[a-z]/i', $raw) && str_contains($raw, '.')) return '';
  $compact = preg_replace('/[^\d+]/', '', $raw);
  if ($compact === '') return '';
  $digits = preg_replace('/\D/', '', $compact);
  if (str_starts_with($digits, '44') && strlen($digits) >= 12) {
    $nat = substr($digits, 2);
  } elseif (str_starts_with($digits, '0')) {
    $nat = substr($digits, 1);
  } else {
    $nat = $digits;
  }
  if (!preg_match('/^[1-9]\d{9}$/', $nat)) return '';
  return '+44' . $nat;
}

function cw_is_tel_target(string $t): bool {
  return strncasecmp(trim($t), 'tel:', 4) === 0;
}

function cw_normalize_target(string $raw): string {
  $raw = trim($raw);
  if ($raw === '') return '';
  if (cw_is_tel_target($raw)) {
    $phone = cw_normalize_uk_phone(substr($raw, 4));
    return $phone !== '' ? 'tel:' . $phone : '';
  }
  $phone = cw_normalize_uk_phone($raw);
  if ($phone !== '') return 'tel:' . $phone;
  if (!preg_match('#^https?://#i', $raw)) $raw = 'https://' . ltrim($raw, '/');
  if (!filter_var($raw, FILTER_VALIDATE_URL)) return '';
  $host = parse_url($raw, PHP_URL_HOST) ?: '';
  if ($host === '' || !str_contains($host, '.')) return '';
  return $raw;
}

function cw_format_uk_phone_display(string $tel): string {
  $n = preg_replace('/^tel:/i', '', trim($tel));
  $n = preg_replace('/\s+/', '', $n);
  if (str_starts_with($n, '+44')) $n = '0' . substr($n, 3);
  if (preg_match('/^(07\d{3})(\d{3})(\d{3})$/', $n, $m)) return $m[1] . ' ' . $m[2] . ' ' . $m[3];
  if (preg_match('/^(0\d{4})(\d{6})$/', $n, $m)) return $m[1] . ' ' . $m[2];
  if (preg_match('/^(0\d{3})(\d{3})(\d{4})$/', $n, $m)) return $m[1] . ' ' . $m[2] . ' ' . $m[3];
  return $n;
}

function cw_target_label(string $t): string {
  if (cw_is_tel_target($t)) return cw_format_uk_phone_display($t);
  return preg_replace('#^https?://#i', '', $t);
}

function cw_site_url(): string {
  $host = $_SERVER['HTTP_HOST'] ?? '';
  if ($host !== '') {
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $https = $https || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    return ($https ? 'https' : 'http') . '://' . $host;
  }
  return rtrim(env('SITE_URL') ?: 'http://localhost', '/');
}

function cw_billing_off(): bool {
  $v = strtolower(trim((string)env('BILLING', 'off')));
  return $v === 'off' || $v === '0' || $v === 'false' || $v === 'none';
}

function cw_cors_allow(): void {
  $origin = rtrim($_SERVER['HTTP_ORIGIN'] ?? '', '/');
  if ($origin === '') return;
  $allowed = array_filter([rtrim(env('SITE_URL') ?: '', '/'), cw_site_url()]);
  $origin_host = parse_url($origin, PHP_URL_HOST) ?: '';
  $ok = in_array($origin, $allowed, true)
    || (CW_IS_LOCAL && (bool)preg_match('/^(localhost|127\.0\.0\.1|.*\.local)$/i', $origin_host));
  if ($ok) header('Access-Control-Allow-Origin: ' . $origin);
}

function cw_owner_session_params(int $lifetime = 604800): array {
  return [
    'lifetime' => $lifetime,
    'path'     => '/',
    'secure'   => !CW_IS_LOCAL,
    'httponly' => true,
    'samesite' => 'Lax',
  ];
}

function cw_owner_session_start(int $lifetime = 604800): void {
  session_name('dm_sess');
  session_set_cookie_params(cw_owner_session_params($lifetime));
  if (session_status() !== PHP_SESSION_ACTIVE) session_start();
}

function cw_is_maintenance(): bool {
  return false;
}

function cw_owner_heatmap_url(): string {
  return cw_site_url() . '/heatmap.html';
}

function cw_exit_if_parked(): void {}

function cw_exit_if_parked_json(): void {}
