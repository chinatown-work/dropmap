<?php
/**
 * webhook.php — Stripe 付款成功回调
 * 位置：public/webhook.php
 *
 * 步骤：
 * 1) Stripe 发 checkout.session.completed 事件到这个 URL
 * 2) 验证签名（用 STRIPE_WEBHOOK_SECRET）
 * 3) 开通二维码、魔法链接、发购买确认邮件（见 checkout_fulfill.php）
 *
 * 部署步骤（第一次）：
 *   a) 上传本文件到 public_html/webhook.php
 *   b) 在 Stripe Dashboard → Developers → Webhooks → Add endpoint
 *      URL: https://example.com/webhook.php
 *      事件: checkout.session.completed
 *   c) 复制 Signing secret (whsec_...) 到 .env:
 *      STRIPE_WEBHOOK_SECRET=whsec_...
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/checkout_fulfill.php';
mysqli_set_charset($conn, 'utf8mb4');

$wh_secret  = env('STRIPE_WEBHOOK_SECRET');
$site_url   = cw_site_url();
$raw_body   = file_get_contents('php://input');
$sig_header = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';

function stripe_verify(string $payload, string $sig_header, string $secret): bool {
  if (!$secret || !$sig_header) return false;
  $parts = [];
  foreach (explode(',', $sig_header) as $part) {
    [$k, $v] = array_pad(explode('=', $part, 2), 2, '');
    $parts[$k] = $v;
  }
  $ts = (int)($parts['t'] ?? 0);
  if (abs(time() - $ts) > 300) return false;
  $signed   = $ts . '.' . $payload;
  $expected = hash_hmac('sha256', $signed, $secret);
  return hash_equals($expected, $parts['v1'] ?? '');
}

if ($wh_secret && !stripe_verify($raw_body, $sig_header, $wh_secret)) {
  error_log('[webhook] signature mismatch');
  http_response_code(400); exit('bad signature');
}

$event = json_decode($raw_body, true);
if (!$event) { http_response_code(400); exit('bad json'); }

if (($event['type'] ?? '') !== 'checkout.session.completed') {
  http_response_code(200); exit('ignored');
}

$session = $event['data']['object'] ?? [];
$result  = cw_fulfill_checkout($conn, $session, $site_url);

if (empty($result['ok'])) {
  error_log('[webhook] fulfill skipped: ' . ($result['reason'] ?? '?') . ' session=' . ($session['id'] ?? ''));
}

http_response_code(200);
echo json_encode(['ok' => !empty($result['ok']), 'email' => $result['email'] ?? '', 'codes' => $result['codes'] ?? 0]);
