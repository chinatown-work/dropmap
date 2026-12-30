<?php
/**
 * send_login.php — POST { email } → magic link email → { ok: true }
 * Always returns ok so the owner list is not leaked.
 */

require_once __DIR__ . '/bootstrap.php';
require CW_PUBLIC . '/email_template.php';
mysqli_set_charset($conn, 'utf8mb4');

header('Content-Type: application/json; charset=utf-8');
cw_cors_allow();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405); echo json_encode(['ok'=>false]); exit;
}

$body  = json_decode(file_get_contents('php://input'), true);
$email = trim($body['email'] ?? '');

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
  echo json_encode(['ok'=>false,'err'=>'invalid email']); exit;
}

if (!cw_mail_enabled()) {
  echo json_encode(['ok'=>false,'err'=>'email unavailable']); exit;
}

$em   = mysqli_real_escape_string($conn, $email);
$site = cw_site_url();

/* 只有买过码的邮箱才发邮件，但两种情况都返回 {ok:true} */
$has = mysqli_fetch_row(mysqli_query($conn, "SELECT 1 FROM qrcodes WHERE email='$em' LIMIT 1"));
if ($has) {
  $token   = bin2hex(random_bytes(24));          // 48 位 hex
  $expires = date('Y-m-d H:i:s', strtotime('+7 days'));
  $now     = date('Y-m-d H:i:s');
  mysqli_query($conn, "INSERT INTO magic_links (email, token, expires_at, created_at)
    VALUES ('$em', '$token', '$expires', '$now')");

  $dash_url = $site . '/a.php?t=' . $token;
  $html = cw_build_login_email(['lang' => 'en', 'dashboard' => $dash_url]);
  cw_send_email($email, 'Your Dropmap dashboard link', $html);

  if (defined('CW_IS_LOCAL') && CW_IS_LOCAL) {
    echo json_encode([
      'ok' => true,
      'local_url' => $dash_url,
      'mail_preview' => $GLOBALS['cw_mail_preview'] ?? '',
    ]);
    exit;
  }
}

echo json_encode(['ok' => true]);
