<?php
/**
 * logout.php — 老板退出登录
 * 清掉 dm_sess 后回到首页。
 */

require_once __DIR__ . '/bootstrap.php';
cw_owner_session_start();

$_SESSION = [];
if (session_status() === PHP_SESSION_ACTIVE) {
  $p = session_get_cookie_params();
  setcookie(session_name(), '', [
    'expires'  => time() - 42000,
    'path'     => $p['path'] ?: '/',
    'domain'   => $p['domain'] ?: '',
    'secure'   => !empty($p['secure']),
    'httponly' => true,
    'samesite' => 'Lax',
  ]);
  session_destroy();
}

header('Location: ' . cw_site_url() . '/');
exit;
