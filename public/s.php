<?php
/**
 * s.php — 二维码扫码跳转端点
 * 位置：public/s.php
 *
 * 已激活：记录扫码 → 跳目标网址
 * 未激活：显示倒计时页（10秒后跳目标网址），提示老板完成购买
 */

require_once __DIR__ . '/bootstrap.php';
mysqli_set_charset($conn, 'utf8mb4');

/* ---- 取 code_id ---- */
$code_id = '';
if (!empty($_GET['_c'])) {
  $code_id = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', $_GET['_c']));
}
if (!$code_id && !empty($_GET['code'])) {
  $code_id = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', $_GET['code']));
}
if (!$code_id) { http_response_code(400); exit('Invalid QR code.'); }

/* ---- 查库 ---- */
$safe = mysqli_real_escape_string($conn, $code_id);
$row  = mysqli_fetch_assoc(mysqli_query($conn,
  "SELECT target_url, shop, postcode, radius, status FROM qrcodes WHERE code_id='$safe' LIMIT 1"));

/* ---- 未激活：显示倒计时页 ---- */
if (!$row) {
  $shop_raw   = trim($_GET['_shop'] ?? '');
  $target_raw = trim($_GET['_to']   ?? '');

  $shop   = mb_substr(htmlspecialchars($shop_raw, ENT_QUOTES, 'UTF-8'), 0, 120);
  $target = cw_normalize_target($target_raw);
  $site   = cw_site_url();
  $has_target = ($target !== '');
  $is_tel = $has_target && cw_is_tel_target($target);
  $show_countdown = $has_target && !$is_tel;
  $target_label = $has_target ? cw_target_label($target) : '';

  http_response_code(200);   // 200 not 404, browser won't block JS redirect
  ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $shop ?: 'QR preview' ?> · Dropmap</title>
<?php if ($has_target && !$is_tel): ?>
<meta http-equiv="refresh" content="11;url=<?= htmlspecialchars($target, ENT_QUOTES) ?>">
<?php endif; ?>
<style>
  :root{--navy:#0b142b;--gold:#f5b301;--muted:#5b6270;--faint:#8b91a0}
  *{box-sizing:border-box}
  html,body{margin:0;height:100%;background:#f6f7f9;
    font-family:'Inter','PingFang SC','Microsoft YaHei',system-ui,sans-serif;
    -webkit-font-smoothing:antialiased}
  body{display:flex;flex-direction:column;align-items:center;justify-content:center;
    padding:24px;min-height:100%}

  .shop-bar{text-align:center;margin-bottom:28px}
  .shop-bar .nm{font-size:22px;font-weight:700;letter-spacing:-.01em;color:var(--navy)}
  .shop-bar .sub{font-size:13px;color:var(--faint);margin-top:4px}

  .card{background:#fff;border:1px solid #e4e4e0;border-radius:20px;
    padding:32px 28px;max-width:380px;width:100%;text-align:center;
    box-shadow:0 12px 44px rgba(20,24,31,.07)}

  /* SVG 倒计时环 */
  .clock-wrap{position:relative;width:110px;height:110px;margin:0 auto 20px}
  .clock-wrap svg{transform:rotate(-90deg)}
  .ring-bg{fill:none;stroke:#e8e8e3;stroke-width:8}
  .ring-fg{fill:none;stroke:var(--gold);stroke-width:8;stroke-linecap:round;
    stroke-dasharray:283;stroke-dashoffset:0;
    transition:stroke-dashoffset 1s linear}
  .ring-fg.done{stroke:#e4e4e0}
  .count{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;
    font-size:36px;font-weight:700;color:var(--navy);font-variant-numeric:tabular-nums}

  .msg{font-size:15px;font-weight:600;color:#14181f;margin:0 0 10px;line-height:1.4}
  .hint{font-size:13px;color:var(--muted);line-height:1.65;margin:0}
  .hint b{color:#14181f}

  .btn{display:inline-block;margin-top:24px;background:var(--navy);color:#fff;
    text-decoration:none;font-size:15px;font-weight:600;border-radius:11px;
    padding:13px 28px;transition:background .15s}
  .btn:hover{background:#182a56}

  .skip{display:<?= $has_target?'block':'none' ?>;
    margin-top:14px;font-size:12px;color:var(--faint)}
  .skip a{color:var(--muted);font-weight:600}

  .powered{margin-top:28px;font-size:11px;color:var(--faint)}
</style>
</head>
<body>

<?php if ($shop): ?>
<div class="shop-bar">
  <div class="nm"><?= $shop ?></div>
  <div class="sub">QR preview</div>
</div>
<?php endif; ?>

<div class="card">
  <?php if (!$is_tel): ?>
  <div class="clock-wrap">
    <svg width="110" height="110" viewBox="0 0 110 110">
      <circle class="ring-bg" cx="55" cy="55" r="45"/>
      <circle class="ring-fg" id="ring" cx="55" cy="55" r="45"/>
    </svg>
    <div class="count" id="cnt"><?= $show_countdown ? 10 : '–' ?></div>
  </div>
  <?php endif; ?>

  <p class="msg">This QR code is not activated yet</p>
  <p class="hint">
    <?php if ($has_target && $is_tel): ?>
      Preview: after the customer confirms the delivery area, they can tap to call<br>
      <b><?= htmlspecialchars($target_label, ENT_QUOTES) ?></b><br><br>
      Go back to your computer and <b>complete the purchase</b> to activate this QR code.
    <?php elseif ($has_target): ?>
      You can preview whether the destination website is correct.<br>
      <b><?= htmlspecialchars(parse_url($target, PHP_URL_HOST) ?: $target, ENT_QUOTES) ?></b><br><br>
      Go back to your computer and <b>complete the purchase</b> to activate this QR code.
    <?php else: ?>
      This QR code is not activated yet. Please ask the shop owner to complete the purchase.
    <?php endif; ?>
  </p>

  <a class="btn" href="<?= htmlspecialchars($site, ENT_QUOTES) ?>">Back to the site to buy</a>

  <?php if ($has_target && $is_tel): ?>
  <a class="btn" href="<?= htmlspecialchars($target, ENT_QUOTES) ?>">Call <?= htmlspecialchars($target_label, ENT_QUOTES) ?></a>
  <?php elseif ($has_target): ?>
  <div class="skip">
    <a href="<?= htmlspecialchars($target, ENT_QUOTES) ?>">Skip to the destination →</a>
  </div>
  <?php endif; ?>
</div>

<div class="powered">Provided by the operator of this Dropmap instance</div>

<?php if ($show_countdown): ?>
<script>
(function(){
  const TOTAL = 10;
  const CIRC  = 2 * Math.PI * 45;   // ≈ 282.7
  const ring  = document.getElementById('ring');
  const cnt   = document.getElementById('cnt');
  const dest  = <?= json_encode($target) ?>;
  let remaining = TOTAL;

  ring.style.strokeDasharray  = CIRC;
  ring.style.strokeDashoffset = 0;

  function tick(){
    remaining--;
    cnt.textContent = remaining;
    // 已消耗比例 → offset
    const done = (TOTAL - remaining) / TOTAL;
    ring.style.strokeDashoffset = CIRC * done;
    if(remaining <= 0){
      ring.classList.add('done');
      window.location.href = dest;
    }
  }

  // 每秒更新一次（第一次在 1 秒后）
  setInterval(tick, 1000);
})();
</script>
<?php endif; ?>

</body>
</html>
<?php
  exit;
}

if (($row['status'] ?? '') !== 'active') {
  $site = cw_site_url();
  http_response_code(410);
  echo '<!doctype html><html lang="en"><head><meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Code unavailable</title>
    <style>body{margin:0;display:flex;align-items:center;justify-content:center;min-height:100vh;
      font-family:system-ui,sans-serif;background:#f6f7f9;text-align:center;padding:24px}
    h1{font-size:20px;margin:0 0 10px;color:#14181f}p{color:#5b6270;font-size:14px;line-height:1.6}
    a{color:#0b142b;font-weight:600}</style>
    </head><body><div><h1>This QR code is no longer active</h1>
    <p>Please contact the restaurant for a current menu.</p>
    <p><a href="'.htmlspecialchars($site, ENT_QUOTES).'">Dropmap</a></p></div></body></html>';
  exit;
}

/* ---- 已激活：记录扫码 + 跳转 customer.html ---- */
$ip = '';
foreach (['HTTP_CF_CONNECTING_IP','HTTP_X_REAL_IP','HTTP_X_FORWARDED_FOR','REMOTE_ADDR'] as $k) {
  $v = trim(explode(',', $_SERVER[$k] ?? '')[0]);
  if (filter_var($v, FILTER_VALIDATE_IP)) { $ip = $v; break; }
}
$ua          = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 512);
$device_hash = hash('sha256', $ip . '|' . $ua);
$today       = date('Y-m-d');
$now         = date('Y-m-d H:i:s');

$dh   = mysqli_real_escape_string($conn, $device_hash);
$ua_s = mysqli_real_escape_string($conn, $ua);
mysqli_query($conn, "INSERT IGNORE INTO scans
  (code_id, scan_date, device_hash, user_agent, created_at)
  VALUES ('$safe', '$today', '$dh', '$ua_s', '$now')");

/* 跳到 customer.html 让顾客输入 postcode（同时也验证配送范围） */
$site = cw_site_url();
$target = trim($row['target_url']);
$norm = cw_normalize_target($target);
$target = $norm !== '' ? $norm : (preg_match('#^https?://#i', $target) ? $target : 'https://' . $target);

$params = http_build_query([
  'code' => $code_id,
  'shop' => $row['shop'],
  'pc'   => $row['postcode'],
  'r'    => (int)($row['radius'] ?? 3) ?: 3,
  'to'   => $target,
]);
header('Location: ' . $site . '/customer.html?' . $params, true, 302);
exit;
