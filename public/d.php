<?php
/**
 * d.php — 司机派发记录页入口
 * 位置：public/d.php
 *
 * URL：https://example.com/d/<driver_token>（经 .htaccess 路由）
 * 验证 driver_token → 取店铺信息 → 跳转 driver.html?shop=...&pc=...&r=...
 */

require_once __DIR__ . '/bootstrap.php';
mysqli_set_charset($conn, 'utf8mb4');

/* ---- 取 token ---- */
$token = '';
if (!empty($_GET['_t'])) {
  $token = preg_replace('/[^a-z0-9]/', '', strtolower($_GET['_t']));
}
if (!$token && !empty($_GET['token'])) {
  $token = preg_replace('/[^a-z0-9]/', '', strtolower($_GET['token']));
}

if (!$token) {
  http_response_code(400); exit('Invalid link.');
}

/* ---- 查库 ---- */
$safe = mysqli_real_escape_string($conn, $token);
$row  = mysqli_fetch_assoc(mysqli_query($conn,
  "SELECT shop, postcode, radius, code_id, status FROM qrcodes WHERE driver_token='$safe' LIMIT 1"));

if (!$row || ($row['status'] ?? '') !== 'active') {
  http_response_code(404);
  echo '<!doctype html><html lang="en"><head><meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Link invalid</title>
    <style>body{margin:0;display:flex;align-items:center;justify-content:center;min-height:100vh;
      font-family:system-ui,sans-serif;background:#f6f7f9;text-align:center;padding:24px}
    h1{font-size:20px;margin:0 0 10px;color:#14181f}p{color:#5b6270;font-size:14px;line-height:1.6}</style>
    </head><body><div><h1>This link is invalid or expired</h1>
    <p>Ask the shop owner for a new driver logging link.</p></div></body></html>';
  exit;
}

/* ---- 跳转到 driver.html 并带入参数 ---- */
$site = cw_site_url();
$params = http_build_query([
  'shop' => $row['shop'],
  'pc'   => $row['postcode'],
  'r'    => $row['radius'],
  'c'    => $row['code_id'],
  'dt'   => $token,          // driver_token，driver.html 用于 API 认证
]);
header('Location: ' . $site . '/driver.html?' . $params, true, 302);
exit;
