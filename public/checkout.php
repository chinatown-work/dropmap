<?php
/**
 * checkout.php — cart → Stripe Checkout, or instant issue when BILLING=off
 */

require_once __DIR__ . '/bootstrap.php';
mysqli_set_charset($conn, 'utf8mb4');

header('Content-Type: application/json; charset=utf-8');
cw_cors_allow();

$secret   = env('STRIPE_SECRET_KEY');
$site_url = cw_site_url();
$billing_off = cw_billing_off();

if (!$billing_off && !$secret) {
  http_response_code(500);
  echo json_encode(['error' => 'Stripe key missing (or set BILLING=off)']);
  exit;
}

// 只接受 POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405); echo json_encode(['error' => 'method not allowed']); exit;
}

$body = json_decode(file_get_contents('php://input'), true);
$items = $body['items'] ?? [];
if (!$items || !is_array($items)) {
  http_response_code(400); echo json_encode(['error' => 'empty cart']); exit;
}

/* ---- 基础校验 ---- */
$PRICE_PENCE = 2000;   // £20
$clean = [];
foreach ($items as $it) {
  $id     = preg_replace('/[^A-Z0-9\-]/', '', strtoupper((string)($it['id'] ?? '')));
  $shop   = mb_substr(trim((string)($it['shop']   ?? '')), 0, 200);
  $pc     = strtoupper(preg_replace('/\s+/', '', (string)($it['postcode'] ?? '')));
  $radius = max(1, min(5, (int)($it['radius'] ?? 3)));
  $target = cw_normalize_target((string)($it['target'] ?? ''));
  $date   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $it['date'] ?? '') ? $it['date'] : date('Y-m-d');
  if (!$id || !$shop || !$pc || $target === '') continue;
  $clean[] = compact('id','shop','pc','radius','target','date');
}
if (!$clean) { http_response_code(400); echo json_encode(['error' => 'invalid cart items']); exit; }

/* ---- 存入 pending_carts ---- */
function uuid4(): string {
  $b = random_bytes(16); $b[6] = chr(ord($b[6])&0x0f|0x40); $b[8] = chr(ord($b[8])&0x3f|0x80);
  return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b),4));
}
$cart_id = uuid4();
$cart_json = json_encode($clean, JSON_UNESCAPED_UNICODE);
mysqli_query($conn, "INSERT INTO pending_carts (cart_id, cart_json, created_at, expires_at)
  VALUES ('".mysqli_real_escape_string($conn,$cart_id)."',
          '".mysqli_real_escape_string($conn,$cart_json)."',
          NOW(), DATE_ADD(NOW(), INTERVAL 2 HOUR))");

if ($billing_off) {
  $email = trim((string)($body['email'] ?? ''));
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['error' => 'email required when BILLING=off']);
    exit;
  }
  require_once __DIR__ . '/checkout_fulfill.php';
  $session = [
    'id' => 'dev_' . $cart_id,
    'customer_email' => $email,
    'metadata' => ['cart_id' => $cart_id],
  ];
  $result = cw_fulfill_checkout($conn, $session, $site_url);
  if (empty($result['ok'])) {
    http_response_code(500);
    echo json_encode(['error' => $result['reason'] ?? 'fulfill failed']);
    exit;
  }
  echo json_encode(['url' => $result['dash_url'] ?: ($site_url . '/heatmap.html')]);
  exit;
}

/* ---- Stripe Checkout Session ---- */
$line_items = [];
foreach ($clean as $i => $it) {
  $desc = $it['pc'] . ' · ' . $it['radius'] . ' mile radius · ' . cw_target_label($it['target']);
  $line_items[$i] = [
    'price_data' => [
      'currency'     => 'gbp',
      'unit_amount'  => $PRICE_PENCE,
      'product_data' => [
        'name'        => 'QR Tracking · ' . $it['shop'],
        'description' => $desc,
      ],
    ],
    'quantity' => 1,
  ];
}

$params = [
  'mode'              => 'payment',
  'customer_creation' => 'always',   // 总是建 Customer 对象方便按 email 查
  'metadata'          => ['cart_id' => $cart_id],
  'payment_intent_data' => ['metadata' => ['cart_id' => $cart_id]],
  // 不用 ?session_id=：cPanel ModSecurity 会把这个参数名当成攻击打成 403
  'success_url'       => $site_url . '/checkout_success.php?sid={CHECKOUT_SESSION_ID}',
  'cancel_url'        => $site_url . '/',
  'line_items'        => $line_items,
  // 让 Stripe 收款页也收邮箱（默认会收，这里显式开启）
  'customer_email'    => null,
];

/* ---- 递归展平数组为 Stripe API 的 x-www-form-urlencoded 格式 ---- */
function flatten(array $arr, string $pfx = ''): array {
  $out = [];
  foreach ($arr as $k => $v) {
    $key = $pfx ? "{$pfx}[{$k}]" : (string)$k;
    if (is_array($v)) $out += flatten($v, $key);
    elseif ($v !== null) $out[$key] = $v;
  }
  return $out;
}

/* ---- 调用 Stripe API ---- */
$ch = curl_init('https://api.stripe.com/v1/checkout/sessions');
curl_setopt_array($ch, [
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_POST           => true,
  CURLOPT_POSTFIELDS     => http_build_query(flatten($params)),
  CURLOPT_USERPWD        => $secret . ':',
  CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
  CURLOPT_TIMEOUT        => 20,
]);
cw_curl_apply_ca($ch);
$resp = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err  = curl_error($ch);
curl_close($ch);

if ($err || $code >= 400) {
  error_log("[checkout] Stripe error $code $err $resp");
  $stripe_msg = '';
  if ($resp) {
    $decoded = json_decode($resp, true);
    $stripe_msg = $decoded['error']['message'] ?? '';
  }
  http_response_code(502);
  echo json_encode([
    'error' => $err ?: ($stripe_msg ?: 'stripe error'),
    'detail' => $code,
  ]);
  exit;
}

$session = json_decode($resp, true);
echo json_encode(['url' => $session['url']]);
