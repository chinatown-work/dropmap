<?php
/**
 * driver_api.php — 司机派发记录 API
 * 位置：public/driver_api.php
 *
 * POST JSON:
 *   { token, postcode, lat, lng, source, count, date, time, drop_id? }
 *   token    = driver_token（URL 参数带过来，用于验证身份）
 *   drop_id  = 有值则更新，无值则新增
 *
 * 返回：{ ok: true, drop_id: N }
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit; }

require_once __DIR__ . '/bootstrap.php';
mysqli_set_charset($conn, 'utf8mb4');

/* ============================================================
   GET ?token=xxx  → 返回当日派发记录列表
   ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
  $token = preg_replace('/[^a-z0-9]/', '', strtolower($_GET['token'] ?? ''));
  if (!$token) { echo json_encode(['ok'=>false,'err'=>'missing token']); exit; }
  $t = mysqli_real_escape_string($conn, $token);

  $chk = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT code_id, status FROM qrcodes WHERE driver_token='$t' LIMIT 1"));
  if (!$chk || ($chk['status'] ?? '') !== 'active') {
    http_response_code(403); echo json_encode(['ok'=>false,'err'=>'invalid token']); exit;
  }

  $today = date('Y-m-d');
  $res = mysqli_query($conn, "SELECT id, postcode, postcode_sec, lat, lng,
      flyer_count, source, drop_date, TIME_FORMAT(drop_time,'%H:%i') AS t
    FROM driver_drops WHERE driver_token='$t' AND drop_date='$today'
    ORDER BY id ASC");

  $rows = [];
  while ($r = mysqli_fetch_assoc($res)) {
    $rows[] = [
      'id'       => (int)$r['id'],
      'drop_id'  => (int)$r['id'],
      'postcode' => $r['postcode'],
      'sec'      => $r['postcode_sec'],
      'lat'      => $r['lat'] !== null ? (float)$r['lat'] : null,
      'lng'      => $r['lng'] !== null ? (float)$r['lng'] : null,
      'count'    => (int)$r['flyer_count'],
      'source'   => $r['source'],
      'day'      => $r['drop_date'],
      'time'     => $r['t'],
    ];
  }
  echo json_encode(['ok'=>true,'records'=>$rows,'today'=>$today], JSON_UNESCAPED_UNICODE);
  exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405); echo json_encode(['ok'=>false]); exit;
}

$b = json_decode(file_get_contents('php://input'), true);

/* ---- 验证 driver_token ---- */
$token = preg_replace('/[^a-z0-9]/', '', strtolower($b['token'] ?? ''));
if (!$token) { http_response_code(400); echo json_encode(['ok'=>false,'err'=>'missing token']); exit; }
$t   = mysqli_real_escape_string($conn, $token);
$row = mysqli_fetch_assoc(mysqli_query($conn, "SELECT code_id, status FROM qrcodes WHERE driver_token='$t' LIMIT 1"));
if (!$row || ($row['status'] ?? '') !== 'active') {
  http_response_code(403); echo json_encode(['ok'=>false,'err'=>'invalid token']); exit;
}
$code_id = $row['code_id'];

/* ---- 清理参数 ---- */
$postcode = strtoupper(preg_replace('/\s+/','',$b['postcode'] ?? ''));
// postcode sector: 例 SW1A1AA → SW1A 1
$pc_full = '';
if (preg_match('/^([A-Z]{1,2}\d[A-Z\d]?)(\d[A-Z]{2})$/', $postcode, $m)) {
  $pc_full = $m[1].' '.$m[2];
}
$pc_sec = '';   // e.g. "SW1A 1"
if ($pc_full) {
  // sector = outward + first digit of inward
  if (preg_match('/^(.+?) (\d)/', $pc_full, $ms)) $pc_sec = $ms[1].' '.$ms[2];
}

$lat     = isset($b['lat']) && is_numeric($b['lat']) ? (float)$b['lat'] : null;
$lng     = isset($b['lng']) && is_numeric($b['lng']) ? (float)$b['lng'] : null;
$source  = in_array($b['source']??'', ['gps','manual']) ? $b['source'] : 'gps';
$count   = max(1, (int)($b['count'] ?? 0));
$date    = preg_match('/^\d{4}-\d{2}-\d{2}$/', $b['date'] ?? '') ? $b['date'] : date('Y-m-d');
$time    = preg_match('/^\d{2}:\d{2}$/', $b['time'] ?? '') ? $b['time'].':00' : date('H:i:s');
$drop_id = isset($b['drop_id']) ? (int)$b['drop_id'] : null;
$now     = date('Y-m-d H:i:s');

$c   = mysqli_real_escape_string($conn, $code_id);
$pc  = mysqli_real_escape_string($conn, $pc_full);
$pcs = mysqli_real_escape_string($conn, $pc_sec);
$src = mysqli_real_escape_string($conn, $source);
$lat_s = $lat !== null ? $lat : 'NULL';
$lng_s = $lng !== null ? $lng : 'NULL';

if ($drop_id) {
  /* ---- 更新（仅允许当日，UTC） ---- */
  $today = date('Y-m-d');
  $res = mysqli_query($conn, "UPDATE driver_drops SET
    postcode='$pc', postcode_sec='$pcs', lat=$lat_s, lng=$lng_s,
    source='$src', flyer_count=$count, drop_time='$time', updated_at='$now'
    WHERE id=$drop_id AND driver_token='$t' AND drop_date='$today'");
  if (!$res || mysqli_affected_rows($conn) === 0) {
    echo json_encode(['ok'=>false,'err'=>'update failed or locked']); exit;
  }
  echo json_encode(['ok'=>true,'drop_id'=>$drop_id]);
} else {
  /* ---- 新增 ---- */
  mysqli_query($conn, "INSERT INTO driver_drops
    (code_id, driver_token, drop_date, drop_time, postcode, postcode_sec,
     lat, lng, flyer_count, source, created_at, updated_at)
    VALUES
    ('$c', '$t', '$date', '$time', '$pc', '$pcs',
     $lat_s, $lng_s, $count, '$src', '$now', '$now')");
  $new_id = (int)mysqli_insert_id($conn);
  echo json_encode(['ok'=>true,'drop_id'=>$new_id]);
}
