<?php
/**
 * checkout_fulfill.php — 付款成功后开通二维码 + 魔法链接 + 发信
 * webhook.php 线上走这条；本地 Stripe 打不到 .local，由 checkout_success.php 补做一次。
 */

require_once __DIR__ . '/bootstrap.php';
require_once CW_PUBLIC . '/email_template.php';

function cw_gen_driver_token(): string {
  $chars = 'abcdefghjkmnpqrstuvwxyz23456789';
  $out = '';
  for ($i = 0; $i < 12; $i++) $out .= $chars[random_int(0, strlen($chars) - 1)];
  return $out;
}

function cw_fulfill_checkout(mysqli $conn, array $session, string $site_url): array {
  $email = $session['customer_details']['email'] ?? $session['customer_email'] ?? '';
  $cart_id = $session['metadata']['cart_id'] ?? '';
  $stripe_session = $session['id'] ?? '';

  if (!$email || !$cart_id) {
    return ['ok' => false, 'reason' => 'missing-data'];
  }

  $safe_cart = mysqli_real_escape_string($conn, $cart_id);
  $row = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT cart_json FROM pending_carts WHERE cart_id='$safe_cart'"));
  if (!$row) {
    return ['ok' => false, 'reason' => 'no-cart', 'email' => $email];
  }
  $items = json_decode($row['cart_json'], true) ?: [];

  $now = date('Y-m-d H:i:s');
  $code_rows = [];
  $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO qrcodes
    (code_id, email, shop, postcode, radius, target_url, generated_date,
     driver_token, stripe_session, activated_at, created_at)
    VALUES (?,?,?,?,?,?,?,?,?,?,?)");

  foreach ($items as $it) {
    $driver = cw_gen_driver_token();
    while (mysqli_fetch_row(mysqli_query($conn, "SELECT 1 FROM qrcodes WHERE driver_token='$driver'"))) {
      $driver = cw_gen_driver_token();
    }
    mysqli_stmt_bind_param($stmt, 'ssssissssss',
      $it['id'], $email, $it['shop'], $it['pc'], $it['radius'],
      $it['target'], $it['date'], $driver, $stripe_session, $now, $now);
    mysqli_stmt_execute($stmt);
    $code_rows[] = array_merge($it, ['driver' => $driver]);
  }

  mysqli_query($conn, "DELETE FROM pending_carts WHERE cart_id='$safe_cart'");

  $dash_url = rtrim($site_url, '/') . '/heatmap.html';

  $codes_for_email = array_map(function ($c) use ($site_url) {
    $base = rtrim($site_url, '/');
    return [
      'id'       => $c['id'],
      'shop'     => $c['shop'],
      'postcode' => $c['pc'],
      'radius'   => $c['radius'],
      'target'   => cw_target_label($c['target']),
      'qr_png'   => 'https://api.qrserver.com/v1/create-qr-code/?size=340x340&margin=10&data='
                    . urlencode($base . '/s/' . $c['id']),
      'driver'   => $base . '/d/' . $c['driver'],
    ];
  }, $code_rows);

  $lang = 'en';
  $subject = 'Receipt: your QR code' . (count($codes_for_email) > 1 ? 's' : '') . ' — Dropmap';

  $sent = false;
  if (cw_mail_enabled()) {
    $html = cw_build_email([
      'email'     => $email,
      'lang'      => $lang,
      'dashboard' => $dash_url,
      'codes'     => $codes_for_email,
      'paid'      => 20 * max(1, count($codes_for_email)),
      'paid_at'   => substr($now, 0, 10),
    ]);
    $sent = cw_send_email($email, $subject, $html);
    if (!$sent) error_log('[fulfill] mail failed for ' . $email);
  }

  return [
    'ok'           => true,
    'email'        => $email,
    'dash_url'     => $dash_url,
    'codes'        => count($code_rows),
    'mail_sent'    => $sent,
    'mail_preview' => $GLOBALS['cw_mail_preview'] ?? '',
  ];
}

function cw_stripe_retrieve_session(string $session_id, string $secret): ?array {
  if (!$session_id || !$secret) return null;
  $ch = curl_init('https://api.stripe.com/v1/checkout/sessions/' . urlencode($session_id));
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_USERPWD        => $secret . ':',
    CURLOPT_TIMEOUT        => 20,
  ]);
  if (function_exists('cw_curl_apply_ca')) cw_curl_apply_ca($ch);
  $resp = curl_exec($ch);
  $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);
  if ($code >= 400 || !$resp) return null;
  $data = json_decode($resp, true);
  return is_array($data) ? $data : null;
}
