<?php
/**
 * 智能建议 —— 热力图右侧卡片的判定规则。
 *
 * Keep this file outside the web root (config/algo/).
 * Change suggestion copy here only.
 *
 * heatmap_api.php 登录后调用 cw_insights()，把结果塞进 JSON。
 * 公开 demo 不走本文件。
 */

if (!function_exists('cw_insight_geo_meters')) {
  function cw_insight_geo_meters(array $a, array $b): float {
    if (count($a) < 2 || count($b) < 2) return 1e12;
    $R = 6371000.0;
    $dLat = deg2rad($b[0] - $a[0]);
    $dLng = deg2rad($b[1] - $a[1]);
    $x = sin($dLat / 2) ** 2
       + cos(deg2rad($a[0])) * cos(deg2rad($b[0])) * sin($dLng / 2) ** 2;
    return 2 * $R * asin(min(1, sqrt($x)));
  }
}

function cw_insight_range_m(): float { return 500.0; }
function cw_insight_hot_mult(): float { return 1.35; }
function cw_insight_cold_mult(): float { return 0.55; }

function cw_insight_rows(array $drops, array $people): array {
  $range = cw_insight_range_m();
  $cars = [];
  foreach ($drops as $d) {
    $cars[] = [
      'sec'    => (string)($d['sec'] ?? ''),
      'll'     => $d['ll'] ?? null,
      'flyers' => (int)($d['flyers'] ?? 0),
      'drops'  => (int)($d['drops'] ?? 1),
      'scans'  => 0,
    ];
  }
  foreach ($people as $p) {
    $pll = $p['ll'] ?? null;
    $n = (int)($p['n'] ?? 1);
    if (!$pll || !$cars) continue;
    $best = -1;
    $bd = $range + 1;
    foreach ($cars as $i => $c) {
      $m = cw_insight_geo_meters($pll, $c['ll'] ?? []);
      if ($m < $bd) { $bd = $m; $best = $i; }
    }
    if ($best >= 0 && $bd <= $range) $cars[$best]['scans'] += $n;
  }
  $totF = 0;
  $inRange = 0;
  foreach ($cars as $c) {
    $totF += $c['flyers'];
    $inRange += $c['scans'];
  }
  $avg = $totF ? $inRange / $totF : 0.0;
  foreach ($cars as &$c) {
    $c['rate'] = $c['flyers'] ? $c['scans'] / $c['flyers'] : 0.0;
  }
  unset($c);
  return ['rows' => $cars, 'avg' => $avg, 'totF' => $totF, 'inRange' => $inRange];
}

function cw_insight_esc(string $s): string {
  return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function cw_insight_pct(float $rate): string {
  return number_format($rate * 100, 1, '.', '');
}

function cw_insight_num(int $n): string {
  return number_format($n, 0, '.', ',');
}

/**
 * $postcode is available for area-specific rules.
 *
 * @return list<array{ic:string,html:string}>
 */
function cw_insights(array $drops, array $people, string $postcode): array {
  $pack = cw_insight_rows($drops, $people);
  $rows = $pack['rows'];
  $avg = $pack['avg'];
  $items = [];

  $strong = null;
  foreach ($rows as $r) {
    if ($r['rate'] > $avg * cw_insight_hot_mult() && $r['scans'] > 0) {
      if ($strong === null || $r['rate'] > $strong['rate']) $strong = $r;
    }
  }
  if ($strong) {
    $items[] = [
      'ic'   => '🔴',
      'html' => '<b>'.cw_insight_esc($strong['sec']).'</b> scan rate within 500 m is <b>'.cw_insight_pct($strong['rate']).'%</b>, well above other drop points. This area is responding — consider dropping more next round.',
    ];
  }

  foreach ($rows as $r) {
    if ($r['scans'] === 0 && $r['flyers'] > 0) {
      $items[] = [
        'ic'   => '⚠️',
        'html' => '<b>'.cw_insight_esc($r['sec']).'</b> dropped <b>'.cw_insight_num($r['flyers']).'</b> leaflets but had no scans within 500 m. Check with the distributor, or whether regulars order in-app without scanning.',
      ];
      break;
    }
  }

  $weak = null;
  foreach ($rows as $r) {
    if ($r['scans'] > 0 && $r['flyers'] > 0 && $r['rate'] < $avg * cw_insight_cold_mult()) {
      if ($weak === null || $r['rate'] < $weak['rate']) $weak = $r;
    }
  }
  if ($weak) {
    $items[] = [
      'ic'   => '🔵',
      'html' => '<b>'.cw_insight_esc($weak['sec']).'</b> scan rate within 500 m is only <b>'.cw_insight_pct($weak['rate']).'%</b>. Next round, drop fewer here or try a stronger offer.',
    ];
  }

  return $items;
}
