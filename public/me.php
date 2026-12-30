<?php
/**
 * me.php — 当前老板登录状态（给前台导航用）
 */

require_once __DIR__ . '/bootstrap.php';
cw_exit_if_parked_json();
cw_owner_session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

echo json_encode([
  'ok'            => true,
  'email'         => $_SESSION['email'] ?? '',
  'impersonating' => !empty($_SESSION['impersonating']),
], JSON_UNESCAPED_UNICODE);
