<?php
/**
 * customer_api.php — 顾客 postcode 记录接口
 * 位置：public/customer_api.php
 *
 * POST JSON: { code_id, customer_postcode }
 * 把顾客 postcode 更新到 scans 表（用 code_id + 今日 + 设备哈希定位那条记录）
 * 返回：{ ok: true }
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit; }

require_once __DIR__ . '/bootstrap.php';
mysqli_set_charset($conn, 'utf8mb4');

$b = json_decode(file_get_contents('php://input'), true);
$code_id = strtoupper(preg_replace('/[^A-Z0-9\-]/','', $b['code_id'] ?? ''));
$raw_pc  = strtoupper(preg_replace('/\s+/', '', $b['customer_postcode'] ?? ''));

if (!$code_id || !$raw_pc) {
  echo json_encode(['ok'=>false,'err'=>'missing params']); exit;
}

/* 规范化 postcode */
$pc_full = '';
if (preg_match('/^([A-Z]{1,2}\d[A-Z\d]?)(\d[A-Z]{2})$/', $raw_pc, $m)) {
  $pc_full = $m[1].' '.$m[2];
}
$pc_sec = '';
if ($pc_full && preg_match('/^(.+?) (\d)/', $pc_full, $ms)) {
  $pc_sec = $ms[1].' '.$ms[2];
}

/* 设备哈希（和 s.php 保持一致） */
$ip = '';
foreach (['HTTP_CF_CONNECTING_IP','HTTP_X_REAL_IP','HTTP_X_FORWARDED_FOR','REMOTE_ADDR'] as $k) {
  $v = trim(explode(',', $_SERVER[$k] ?? '')[0]);
  if (filter_var($v, FILTER_VALIDATE_IP)) { $ip = $v; break; }
}
$ua          = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 512);
$device_hash = hash('sha256', $ip . '|' . $ua);
$today       = date('Y-m-d');

$c   = mysqli_real_escape_string($conn, $code_id);
$qr  = mysqli_fetch_assoc(mysqli_query($conn, "SELECT status FROM qrcodes WHERE code_id='$c' LIMIT 1"));
if (!$qr || ($qr['status'] ?? '') !== 'active') {
  http_response_code(403);
  echo json_encode(['ok'=>false,'err'=>'inactive']);
  exit;
}
$pc  = mysqli_real_escape_string($conn, $pc_full);
$pcs = mysqli_real_escape_string($conn, $pc_sec);
$dh  = mysqli_real_escape_string($conn, $device_hash);

/* 更新 scans 表里当日该设备的记录，加上顾客 postcode */
mysqli_query($conn, "UPDATE scans SET postcode='$pc', postcode_sec='$pcs'
  WHERE code_id='$c' AND scan_date='$today' AND device_hash='$dh'");

/* 如果没有对应的 scan 记录（比如直接打开 customer.html 测试），先插入一条 */
if (mysqli_affected_rows($conn) === 0) {
  $ua_s = mysqli_real_escape_string($conn, $ua);
  $now  = date('Y-m-d H:i:s');
  mysqli_query($conn, "INSERT IGNORE INTO scans
    (code_id, scan_date, postcode, postcode_sec, device_hash, user_agent, created_at)
    VALUES ('$c', '$today', '$pc', '$pcs', '$dh', '$ua_s', '$now')");
}

echo json_encode(['ok' => true]);
