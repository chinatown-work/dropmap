<?php
// Load config/.env (or ENV_FILE) and expose env().

if (!defined('ENV_BOOTSTRAP_READY')) define('ENV_BOOTSTRAP_READY', 1);

if (!function_exists('env__log')) {
  function env__log($msg){ error_log('[env] '.$msg); }
}

if (!function_exists('env')) {
  function env($key, $default=''){
    $v = null;
    if (isset($_ENV[$key])) $v = $_ENV[$key];
    if (($v === null || $v === '') && function_exists('getenv')) {
      $g = getenv($key);
      if ($g !== false && $g !== null && $g !== '') $v = $g;
    }
    return ($v === null || $v === '') ? $default : $v;
  }
}

if (!function_exists('env__parse_line')) {
  function env__parse_line($line){
    $line = preg_replace('/^\xEF\xBB\xBF/', '', $line);
    $line = trim($line);
    if ($line === '' || $line[0]==='#' || $line[0]===';') return null;
    if (stripos($line, 'export ') === 0) $line = trim(substr($line, 7));
    $pos = strpos($line, '=');
    if ($pos === false) return null;
    $key = trim(substr($line, 0, $pos));
    $val = trim(substr($line, $pos+1));
    if ($val !== '' && ($val[0] === '"' || $val[0] === "'")) {
      $q = $val[0];
      if (substr($val, -1) === $q) $val = substr($val, 1, -1);
    } else {
      if (false !== ($hp = strpos($val, ' #'))) $val = substr($val, 0, $hp);
      $val = rtrim($val);
    }
    $key = trim(preg_replace('/^\xEF\xBB\xBF/', '', $key));
    return ($key === '') ? null : [$key, $val];
  }
}

if (!function_exists('env__load_file')) {
  function env__load_file($path, $override=false){
    if (!is_readable($path)) return false;
    $lines = @file($path, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) return false;
    $loaded = 0;
    foreach ($lines as $line){
      $pair = env__parse_line($line);
      if (!$pair) continue;
      [$k,$v] = $pair;
      $already = isset($_ENV[$k]) ? (string)$_ENV[$k] : (getenv($k) ?: null);
      if (!$override && $already !== null && $already !== '') continue;
      $_ENV[$k] = $v;
      if (function_exists('putenv')) @putenv($k.'='.$v);
      $loaded++;
    }
    return $loaded>0;
  }
}

$here = __DIR__;
$candidates = array_values(array_unique(array_filter([
  $here . '/.env',
  $here . '/.env.local',
  getenv('ENV_FILE') ?: ($_ENV['ENV_FILE'] ?? null),
])));

foreach ($candidates as $p) { if ($p) env__load_file($p, false); }
