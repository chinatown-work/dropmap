<?php
/**
 * checkout_success.php — Stripe 付款成功后的落地页
 *
 * 线上：只提示去查邮件；开通由 webhook.php 完成。
 * 本地：Stripe 云端打不到 .local，这里用 session_id 向 Stripe 拉订单并当场开通。
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/checkout_fulfill.php';

$local = defined('CW_IS_LOCAL') && CW_IS_LOCAL;
$dash_url = '';
$mail_preview = '';
// In production the webhook sends the email, so rely on whether mail is set up.
$mail_on = cw_mail_enabled();
$session_id = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($_GET['sid'] ?? $_GET['session_id'] ?? ''));

if ($local && $session_id) {
  $secret = env('STRIPE_SECRET_KEY');
  $site_url = cw_site_url();
  $session = cw_stripe_retrieve_session($session_id, $secret);
  if ($session && (($session['payment_status'] ?? '') === 'paid' || ($session['status'] ?? '') === 'complete')) {
    $result = cw_fulfill_checkout($conn, $session, $site_url);
    if (!empty($result['dash_url'])) $dash_url = $result['dash_url'];
    if (!empty($result['mail_preview'])) $mail_preview = $result['mail_preview'];
    if (!empty($result['ok'])) $mail_on = !empty($result['mail_sent']);
  }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Payment successful · Dropmap</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
  :root{--navy:#0b142b;--gold:#f5b301;--ok:#1f9d63}
  *{box-sizing:border-box}
  body{margin:0;min-height:100vh;display:flex;flex-direction:column;align-items:center;
    justify-content:center;background:#f6f7f9;font-family:'Inter','PingFang SC','Microsoft YaHei',sans-serif;
    -webkit-font-smoothing:antialiased;padding:24px;text-align:center;color:#14181f}
  .card{background:#fff;border:1px solid #e4e4e0;border-radius:20px;padding:36px 28px;
    max-width:420px;width:100%;box-shadow:0 12px 44px rgba(20,24,31,.07)}
  .tick{width:62px;height:62px;border-radius:50%;background:rgba(31,157,99,.13);
    display:grid;place-items:center;margin:0 auto 20px}
  .tick svg{width:32px;height:32px;color:var(--ok)}
  h1{font-size:22px;font-weight:700;margin:0 0 12px;letter-spacing:-.01em}
  .msg{font-size:15px;color:#5b6270;line-height:1.7;margin:0 0 26px}
  .msg b{color:#14181f}
  .steps{text-align:left;background:#fbfbf9;border:1px solid #e8e8e3;border-radius:12px;
    padding:16px 18px;font-size:13.5px;line-height:1.7;color:#5b6270;margin-bottom:22px}
  .steps li{margin:4px 0}
  .steps li b{color:#14181f}
  .btn{display:block;background:var(--navy);color:#fff;text-decoration:none;font-size:16px;font-weight:700;
    border-radius:12px;padding:15px 20px;transition:background .15s}
  .btn:hover{background:#182a56}
  .btn + .btn{margin-top:10px;background:#fff;color:var(--navy);border:1.5px solid #dcdcd6}
  .note{margin-top:18px;font-size:12px;color:#9aa0ab;line-height:1.6}
</style>
</head>
<body>
  <div class="card">
    <div class="tick">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
           stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg>
    </div>
    <h1>Payment successful ✓</h1>
    <?php if (!$mail_on): ?>
    <p class="msg">Thank you. Open your dashboard to see and download your <b>QR code</b>.</p>
    <?php elseif ($local): ?>
    <p class="msg">Local email goes to <b>Mailpit</b> on this machine, not a real inbox. The QR code has been activated now.</p>
    <?php else: ?>
    <p class="msg">Thank you. A <b>receipt</b> with your QR code is on its way to your email (check spam too). Stripe will also send a card payment receipt.</p>
    <?php endif; ?>

    <div class="steps">
      <ol style="margin:0;padding-left:20px">
        <?php if ($mail_on): ?>
        <li>Open the receipt in your email and save or download the QR code</li>
        <li>Send the QR code to your printer and put it in the most visible place on the menu</li>
        <li>When you need the dashboard, use the link in the email steps</li>
        <?php else: ?>
        <li>Open your dashboard and download the QR code</li>
        <li>Send the QR code to your printer and put it in the most visible place on the menu</li>
        <li>Come back to the dashboard any time to see your results</li>
        <?php endif; ?>
      </ol>
    </div>

    <?php
      $dash_href = $dash_url !== '' ? $dash_url : '/heatmap.html';
    ?>
    <a class="btn" href="<?= htmlspecialchars($dash_href, ENT_QUOTES, 'UTF-8') ?>">Open dashboard</a>
    <?php if ($mail_preview): ?>
    <a class="btn" href="<?= htmlspecialchars($mail_preview, ENT_QUOTES, 'UTF-8') ?>" target="_blank">Preview email</a>
    <?php endif; ?>

    <p class="note">
      <?php if (!$mail_on): ?>
      Need help? Contact support@example.com
      <?php elseif ($local): ?>
      Locally you can read the receipt in Mailpit; you can also preview the layout at <a href="/email_template.php">/email_template.php</a>.
      <?php else: ?>
      Email usually arrives within a few minutes. If it never shows up, contact support@example.com
      <?php endif; ?>
    </p>
  </div>
<script>try{localStorage.removeItem('cw_cart');}catch(e){}</script>
</body>
</html>
