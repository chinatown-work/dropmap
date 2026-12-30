<?php
/**
 * heatmap_api.php — 热力图数据 API（session 验证）
 * 位置：public/heatmap_api.php
 * 返回：{ ok, codes: [ { id, shop, postcode, radius, bought, center, drops, people } ] }
 */

require_once __DIR__ . '/bootstrap.php';
require_once CW_ALGO . '/insights.php';
cw_exit_if_parked_json();
cw_owner_session_start();
header('Content-Type: application/json; charset=utf-8');
mysqli_set_charset($conn, 'utf8mb4');

$filter = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', $_GET['code'] ?? ''));
$where  = $filter ? "WHERE code_id='".mysqli_real_escape_string($conn,$filter)."'" : '';

$res = mysqli_query($conn, "SELECT code_id, shop, postcode, radius, driver_token, target_url, created_at
  FROM qrcodes $where ORDER BY created_at DESC");
$qcodes = [];
while ($r = mysqli_fetch_assoc($res)) $qcodes[] = $r;

/* ---- 地理编码（简单内存缓存） ---- */
$geo_cache = [];
function geocode($pc) {
  global $geo_cache;
  $k = strtoupper(preg_replace('/\s+/','',$pc));
  if (array_key_exists($k, $geo_cache)) return $geo_cache[$k];
  $ctx = cw_http_context(['timeout'=>4]);
  // 先尝试完整 postcode
  $r = @file_get_contents('https://api.postcodes.io/postcodes/'.urlencode($k), false, $ctx);
  if ($r) {
    $j = json_decode($r, true);
    if ($j && isset($j['result']['latitude'])) {
      $geo_cache[$k] = [(float)$j['result']['latitude'], (float)$j['result']['longitude']];
      return $geo_cache[$k];
    }
  }
  // 搜索（用于 sector 格式如 SW1A 1）
  $r2 = @file_get_contents('https://api.postcodes.io/postcodes?q='.urlencode($pc).'&limit=1', false, $ctx);
  if ($r2) {
    $j2 = json_decode($r2, true);
    if ($j2 && !empty($j2['result'])) {
      $geo_cache[$k] = [(float)$j2['result'][0]['latitude'], (float)$j2['result'][0]['longitude']];
      return $geo_cache[$k];
    }
  }
  $geo_cache[$k] = null;
  return null;
}

function geo_meters($a, $b) {
  if (!$a || !$b) return 1e12;
  $R = 6371000.0;
  $dLat = deg2rad($b[0] - $a[0]);
  $dLng = deg2rad($b[1] - $a[1]);
  $x = sin($dLat/2)**2 + cos(deg2rad($a[0])) * cos(deg2rad($b[0])) * sin($dLng/2)**2;
  return 2 * $R * asin(min(1, sqrt($x)));
}

$output = [];
foreach ($qcodes as $c) {
  $cid = mysqli_real_escape_string($conn, $c['code_id']);

  /* 店铺中心坐标 */
  $center = geocode($c['postcode']) ?? [51.5010, -0.1416];

  /* 派发点：按 GPS（约 100 米内合并），不再按邮编区段捏成一个点 */
  $drop_res = mysqli_query($conn, "
    SELECT postcode_sec, flyer_count, lat, lng
    FROM driver_drops WHERE code_id='$cid'");
  $drops = [];
  while ($d = mysqli_fetch_assoc($drop_res)) {
    $sec = $d['postcode_sec'] ?: '';
    $ll = ($d['lat'] !== null && $d['lng'] !== null && $d['lat'] !== '' && $d['lng'] !== '')
        ? [(float)$d['lat'], (float)$d['lng']]
        : ($sec ? geocode($sec) : null);
    if (!$ll) continue;
    $merged = false;
    for ($i = 0; $i < count($drops); $i++) {
      if (geo_meters($drops[$i]['ll'], $ll) <= 100) {
        $drops[$i]['flyers'] += (int)$d['flyer_count'];
        $drops[$i]['drops'] += 1;
        $merged = true;
        break;
      }
    }
    if (!$merged) {
      $drops[] = ['sec'=>$sec,'ll'=>$ll,'flyers'=>(int)$d['flyer_count'],'drops'=>1];
    }
  }

  /* 扫码：按完整邮编定位，一人一个点 */
  $scan_res = mysqli_query($conn, "
    SELECT postcode, postcode_sec, COUNT(*) AS cnt
    FROM scans WHERE code_id='$cid'
      AND ((postcode IS NOT NULL AND postcode != '') OR (postcode_sec IS NOT NULL AND postcode_sec != ''))
    GROUP BY postcode, postcode_sec");
  $people = [];
  while ($s = mysqli_fetch_assoc($scan_res)) {
    $pc = trim($s['postcode'] ?? '') ?: trim($s['postcode_sec'] ?? '');
    if ($pc === '') continue;
    $ll = geocode($pc);
    if (!$ll) continue;
    $people[] = ['pc'=>$pc,'ll'=>$ll,'n'=>(int)$s['cnt']];
  }

  $output[] = [
    'id'          => $c['code_id'],
    'shop'        => $c['shop'],
    'postcode'    => $c['postcode'],
    'radius'      => (int)$c['radius'],
    'bought'      => substr($c['created_at'], 0, 10),
    'center'      => $center,
    'driverToken' => $c['driver_token'],
    'target'      => $c['target_url'],
    'drops'       => $drops,
    'people'      => $people,
    'insights'    => cw_insights($drops, $people, $c['postcode']),
  ];
}

echo json_encode([
  'ok'=>true,
  'codes'=>$output,
  'impersonating'=> !empty($_SESSION['impersonating']),
  'email'=> $_SESSION['email'] ?? '',
], JSON_UNESCAPED_UNICODE);
