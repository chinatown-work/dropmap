<?php
/**
 * email_template.php — 购买成功邮件模板（可直接在浏览器预览）
 * ============================================================
 * 用法：
 *   预览：把本文件放到网站目录，浏览器打开
 *         https://example.com/email_template.php
 *         加 ?lang=en 看英文版；加 ?n=3 模拟买了 3 个二维码
 *
 *   实际发送（Stripe webhook 收到 checkout.session.completed 后）：
 *         require 'email_template.php';
 *         $html = cw_build_email($order);      // $order 见下方结构
 *         cw_send_email($order['email'], $subject, $html);
 *
 * 设计原则：极简、大字、少术语，老一代华人也能看懂。
 * 购买信是收据（金额 + 二维码 + 步骤）；后台登录只做成步骤里的普通链接。
 * Stripe 会另外自动发一封卡支付凭证。
 */

/* ============================================================
   邮件正文生成
   $order = [
     'email'      => 'boss@example.com',
     'lang'       => 'zh' | 'en',
     'dashboard'  => 'https://example.com/a/<很长的一次性 token>',
     'codes'      => [
        [ 'id'=>'DM-8F3A21', 'shop'=>'High Street Takeaway', 'postcode'=>'SW1A 1AA',
          'radius'=>3, 'target'=>'example.com',
          'qr_png'=>'https://example.com/qr/DM-8F3A21.png',
          'driver'=>'https://example.com/d/k7m2p9xq4rtb' ],
        ...
     ],
   ]
   ============================================================ */

function cw_build_email(array $o): string {
  $lang  = ($o['lang'] ?? 'en') === 'zh' ? 'zh' : 'en';
  $codes = $o['codes'] ?? [];
  $n     = count($codes);
  $dash  = $o['dashboard'] ?? '#';
  $paid  = (int)($o['paid'] ?? (20 * max(1, $n)));
  $when  = $o['paid_at'] ?? date('Y-m-d');

  $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
  $dash_e = $e($dash);
  $dash_a = '<a href="'.$dash_e.'" style="color:#0b142b;font-weight:700;text-decoration:underline">';

  $T = $lang === 'zh' ? [
    'preheader' => '付款成功。这是您的收据，内含二维码。',
    'receipt'   => '收据',
    'hi'        => '您好，付款已确认。',
    'intro'     => $n > 1
        ? "下面是您购买的 {$n} 个二维码，请保存这封邮件。"
        : '下面是您购买的二维码，请保存这封邮件。',
    'paid_line' => '已支付 £'.$paid.' · '.$n.' × £20 · 一次性，无订阅',
    'stripe'    => '银行卡凭证由 Stripe 另发；这封是我们的购买收据。',
    'codes_h'   => $n > 1 ? '您的二维码' : '您的二维码',
    'lbl_pc'    => '店铺 postcode',
    'lbl_rad'   => '送餐半径',
    'lbl_web'   => '顾客扫码后进入',
    'lbl_id'    => '编号',
    'lbl_drv'   => '派发员链接',
    'miles'     => '英里',
    'steps_h'   => '接下来怎么做',
    'steps'     => [
        $dash_a.'进入后台</a>下载二维码图片。',
        '把图片发给印刷菜单的打印店，请他们放在菜单最显眼的位置。',
        '菜单照常按区域派发。之后随时'.$dash_a.'回后台</a>看哪一片区域反应最好。',
    ],
    'tip_h'     => '小提示',
    'tip'       => '下次重新印菜单时，建议再买一个新的二维码。这样后台才能分开显示新旧两批的效果；共用同一个码，扫码会混在一起，没法比较。',
    'help'      => '有任何问题，直接回复这封邮件。',
    'foot_co'   => 'Dropmap · self-hosted',
    'foot_why'  => '您收到这封邮件，是因为这个 Dropmap 实例为您开通了二维码。',
  ] : [
    'preheader' => 'Payment received. This is your receipt, with the QR code inside.',
    'receipt'   => 'Receipt',
    'hi'        => 'Hello — payment confirmed.',
    'intro'     => $n > 1
        ? "Here are the {$n} QR codes you bought. Please keep this email."
        : 'Here is the QR code you bought. Please keep this email.',
    'paid_line' => 'Paid £'.$paid.' · '.$n.' × £20 · one-off, no subscription',
    'stripe'    => 'Stripe will send a separate card receipt; this email is our purchase receipt.',
    'codes_h'   => 'Your QR codes',
    'lbl_pc'    => 'Shop postcode',
    'lbl_rad'   => 'Delivery radius',
    'lbl_web'   => 'Customers land on',
    'lbl_id'    => 'Code number',
    'lbl_drv'   => 'Distributor link',
    'miles'     => 'miles',
    'steps_h'   => 'What to do next',
    'steps'     => [
        $dash_a.'Open your dashboard</a> to download the QR image.',
        'Send the image to your printer and ask them to place it prominently on the menu.',
        'Distribute the menus as usual. You can '.$dash_a.'return to the dashboard</a> any time to see which areas responded best.',
    ],
    'tip_h'     => 'One tip',
    'tip'       => 'Next time you reprint, buy a new QR code so old and new batches stay separate. Reusing the same code mixes all scans together.',
    'help'      => 'Any questions, just reply to this email.',
    'foot_co'   => 'Dropmap · self-hosted',
    'foot_why'  => 'You received this email because a QR code was issued on this Dropmap instance.',
  ];

  $when_e = $e($when);

  /* ---- 每个二维码一块 ---- */
  $blocks = '';
  foreach ($codes as $c) {
    $qr     = $e($c['qr_png'] ?? '');
    $shop   = $e($c['shop'] ?? '');
    $id     = $e($c['id'] ?? '');
    $pcode  = $e($c['postcode'] ?? '');
    $radius = $e($c['radius'] ?? '');
    $target = $e($c['target'] ?? '');
    $driver = $e($c['driver'] ?? '');
    $drv_line = $driver !== ''
      ? '<br><span style="color:#8b91a0;">'.$T['lbl_drv'].'</span>&nbsp; '
        . '<a href="'.$driver.'" style="color:#0b142b;font-weight:600;word-break:break-all;">'.$driver.'</a>'
      : '';

    $blocks .= <<<HTML
    <tr><td style="padding:0 0 16px;">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
             style="border:1px solid #e4e4e0;border-radius:14px;background:#ffffff;">
        <tr>
          <td style="padding:22px 22px 6px;">
            <div style="font-size:19px;font-weight:700;color:#14181f;line-height:1.3;">{$shop}</div>
          </td>
        </tr>
        <tr>
          <td align="center" style="padding:12px 22px 4px;">
            <img src="{$qr}" width="200" height="200" alt="QR"
                 style="display:block;border:1px solid #eceae4;border-radius:10px;">
          </td>
        </tr>
        <tr>
          <td style="padding:14px 22px 22px;font-size:14px;color:#5b6270;line-height:1.9;">
            <span style="color:#8b91a0;">{$T['lbl_pc']}</span>&nbsp; <b style="color:#14181f;">{$pcode}</b><br>
            <span style="color:#8b91a0;">{$T['lbl_rad']}</span>&nbsp; <b style="color:#14181f;">{$radius} {$T['miles']}</b><br>
            <span style="color:#8b91a0;">{$T['lbl_web']}</span>&nbsp; <b style="color:#14181f;">{$target}</b><br>
            <span style="color:#8b91a0;">{$T['lbl_id']}</span>&nbsp; <b style="color:#14181f;font-family:monospace;">{$id}</b>
            {$drv_line}
          </td>
        </tr>
      </table>
    </td></tr>
HTML;
  }

  $steps = '';
  foreach ($T['steps'] as $i => $s) {
    $num = $i + 1;
    $steps .= '<tr>'
      . '<td width="30" valign="top" style="padding:0 0 12px;">'
      . '<div style="width:22px;height:22px;border-radius:11px;background:#0b142b;color:#ffffff;'
      . 'font-size:12px;font-weight:700;text-align:center;line-height:22px;">' . $num . '</div></td>'
      . '<td valign="top" style="padding:1px 0 12px;font-size:14.5px;color:#33383f;line-height:1.55;">'
      . $s . '</td></tr>';
  }

  $preheader = $e($T['preheader']);
  $paid_line = $e($T['paid_line']);
  $stripe_n  = $e($T['stripe']);
  $hi        = $e($T['hi']);
  $intro     = $e($T['intro']);
  $receipt   = $e($T['receipt']);

  return <<<HTML
<!doctype html>
<html lang="{$lang}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Dropmap</title>
</head>
<body style="margin:0;padding:0;background:#f4f4f0;">
  <div style="display:none;max-height:0;overflow:hidden;opacity:0;">{$preheader}</div>

  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f0;">
    <tr><td align="center" style="padding:28px 14px 40px;">

      <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
             style="max-width:560px;font-family:-apple-system,'Segoe UI','PingFang SC','Microsoft YaHei',Roboto,Helvetica,Arial,sans-serif;">

        <tr><td style="padding:0 4px 20px;">
          <span style="display:inline-block;width:40px;height:40px;border-radius:10px;background:#0b142b;
                color:#ffffff;font-size:13px;font-weight:700;text-align:center;line-height:40px;
                vertical-align:middle;letter-spacing:-.04em;">DM</span>
          <span style="font-size:16px;font-weight:700;color:#0b142b;vertical-align:middle;
                margin-left:10px;letter-spacing:-.01em;">Dropmap</span>
        </td></tr>

        <tr><td style="background:#ffffff;border:1px solid #e4e4e0;border-radius:14px;padding:26px 22px;">
          <div style="font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#8b91a0;margin-bottom:8px;">{$receipt}</div>
          <div style="font-size:21px;font-weight:700;color:#14181f;line-height:1.4;margin-bottom:8px;">{$hi}</div>
          <div style="font-size:15px;color:#5b6270;line-height:1.65;margin-bottom:16px;">{$intro}</div>
          <div style="font-size:16px;font-weight:700;color:#0b142b;margin-bottom:4px;">{$paid_line}</div>
          <div style="font-size:13px;color:#8b91a0;">{$when_e}</div>
          <div style="font-size:12.5px;color:#8b91a0;line-height:1.6;margin-top:12px;padding-top:12px;border-top:1px solid #f0efe9;">{$stripe_n}</div>
        </td></tr>

        <tr><td style="height:22px;"></td></tr>

        <tr><td style="padding:0 4px 10px;font-size:13px;font-weight:700;color:#8b91a0;
              letter-spacing:.06em;text-transform:uppercase;">{$T['codes_h']}</td></tr>
        <tr><td>
          <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
            {$blocks}
          </table>
        </td></tr>

        <tr><td style="height:6px;"></td></tr>

        <tr><td style="background:#ffffff;border:1px solid #e4e4e0;border-radius:14px;padding:22px;">
          <div style="font-size:15px;font-weight:700;color:#14181f;margin-bottom:16px;">{$T['steps_h']}</div>
          <table role="presentation" cellpadding="0" cellspacing="0" width="100%">{$steps}</table>
        </td></tr>

        <tr><td style="height:16px;"></td></tr>

        <tr><td style="background:#fffdf5;border:1px solid #f0dfae;border-radius:14px;padding:18px 20px;">
          <div style="font-size:14px;font-weight:700;color:#4a3a08;margin-bottom:7px;">{$T['tip_h']}</div>
          <div style="font-size:13.5px;color:#5c4a12;line-height:1.7;">{$T['tip']}</div>
        </td></tr>

        <tr><td style="height:22px;"></td></tr>

        <tr><td style="padding:0 6px;font-size:13.5px;color:#5b6270;line-height:1.7;">{$T['help']}</td></tr>
        <tr><td style="padding:20px 6px 0;border-top:1px solid #e4e4e0;margin-top:20px;">
          <div style="font-size:11.5px;color:#8b91a0;line-height:1.7;padding-top:16px;">
            {$T['foot_co']}<br>{$T['foot_why']}
          </div>
        </td></tr>

      </table>
    </td></tr>
  </table>
</body>
</html>
HTML;
}

/* ============================================================
   登录邮件（老板在主页「进入后台」输入邮箱后发这封）
   $o = [ 'lang'=>'zh'|'en', 'dashboard'=>'https://example.com/a/<token>' ]
   只有一个目的：让他点进后台。不重复二维码信息。
   ============================================================ */
function cw_build_login_email(array $o): string {
  $lang = ($o['lang'] ?? 'en') === 'zh' ? 'zh' : 'en';
  $dash = $o['dashboard'] ?? '#';

  $T = $lang === 'zh' ? [
    'preheader' => '点击进入您的后台，查看传单派发成果。',
    'hi'        => '您好，',
    'intro'     => '点下面的按钮就能进入您的后台。',
    'btn'       => '打开我的后台',
    'note'      => '这个链接 7 天内有效，期间可以重复使用。不用密码。',
    'nores'     => '如果不是您本人要求登录，忽略这封邮件即可，您的资料不会有任何变化。',
    'help'      => '有任何问题，直接回复这封邮件。',
    'foot_co'   => 'Dropmap · self-hosted',
  ] : [
    'preheader' => 'Tap to open your dashboard and see your leaflet results.',
    'hi'        => 'Hello,',
    'intro'     => 'Tap the button below to open your dashboard.',
    'btn'       => 'Open my dashboard',
    'note'      => 'This link works for 7 days and can be used more than once. No password needed.',
    'nores'     => 'If you did not ask to sign in, you can ignore this email — nothing will change.',
    'help'      => 'Any questions, just reply to this email.',
    'foot_co'   => 'Dropmap · self-hosted',
  ];

  $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
  $preheader = $e($T['preheader']);

  return <<<HTML
<!doctype html>
<html lang="{$lang}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Dropmap</title></head>
<body style="margin:0;padding:0;background:#f4f4f0;">
  <div style="display:none;max-height:0;overflow:hidden;opacity:0;">{$preheader}</div>
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f0;">
    <tr><td align="center" style="padding:36px 14px 46px;">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
             style="max-width:520px;font-family:-apple-system,'Segoe UI','PingFang SC','Microsoft YaHei',Roboto,Helvetica,Arial,sans-serif;">

        <tr><td style="padding:0 4px 20px;">
          <span style="display:inline-block;width:40px;height:40px;border-radius:10px;background:#0b142b;
                color:#ffffff;font-size:13px;font-weight:700;text-align:center;line-height:40px;
                vertical-align:middle;letter-spacing:-.04em;">DM</span>
          <span style="font-size:16px;font-weight:700;color:#0b142b;vertical-align:middle;
                margin-left:10px;letter-spacing:-.01em;">Dropmap</span>
        </td></tr>

        <tr><td style="background:#ffffff;border:1px solid #e4e4e0;border-radius:14px;padding:28px 24px;">
          <div style="font-size:15px;color:#5b6270;margin-bottom:6px;">{$T['hi']}</div>
          <div style="font-size:20px;font-weight:700;color:#14181f;line-height:1.45;margin-bottom:24px;">
            {$T['intro']}
          </div>
          <a href="{$dash}" style="display:block;background:#0b142b;color:#ffffff;text-decoration:none;
             font-size:17px;font-weight:700;text-align:center;padding:17px 20px;border-radius:12px;">
            {$T['btn']}
          </a>
          <div style="font-size:13px;color:#8b91a0;line-height:1.7;margin-top:16px;">{$T['note']}</div>
          <div style="font-size:12.5px;color:#a4a9b4;line-height:1.7;margin-top:12px;
                border-top:1px solid #f0efe9;padding-top:14px;">{$T['nores']}</div>
        </td></tr>

        <tr><td style="height:20px;"></td></tr>
        <tr><td style="padding:0 6px;font-size:13.5px;color:#5b6270;line-height:1.7;">{$T['help']}</td></tr>
        <tr><td style="padding:18px 6px 0;border-top:1px solid #e4e4e0;">
          <div style="font-size:11.5px;color:#8b91a0;line-height:1.7;padding-top:14px;">{$T['foot_co']}</div>
        </td></tr>
      </table>
    </td></tr>
  </table>
</body>
</html>
HTML;
}

/* ============================================================
   发送 — 走 Gmail API（Service Account + Domain-wide Delegation）
   邮件从 Google 服务器发出，邮件头只有 Google 的 IP，服务器 IP 完全不暴露。
   依赖：
     config/gmail_service_account.json  （Service Account 密钥）
   不需要任何第三方库，纯 PHP + cURL + OpenSSL。
   ============================================================ */
function cw_save_local_mail_preview(string $to, string $html): string {
  $dir = CW_PUBLIC . '/_mail_out';
  if (!is_dir($dir)) @mkdir($dir, 0700, true);
  $safe = preg_replace('/[^a-z0-9@._-]+/i', '_', $to);
  $fn = date('Ymd-His') . '-' . $safe . '.html';
  if (@file_put_contents($dir . '/' . $fn, $html) === false) return '';
  $rel = '/_mail_out/' . $fn;
  $GLOBALS['cw_mail_preview'] = $rel;
  return $rel;
}

/** Local Mailpit：优先读 SMTP_HOST/PORT，否则从 php.ini 的 sendmail_path 解析 --smtp-addr。 */
function cw_local_smtp_addr(): array {
  $host = trim((string)env('SMTP_HOST', ''));
  $port = (int)env('SMTP_PORT', 0);
  if ($host !== '' && $port > 0) return [$host, $port];
  $path = (string)ini_get('sendmail_path');
  if (preg_match('/--smtp-addr=(\S+)/', $path, $m)) {
    $parts = explode(':', $m[1], 2);
    return [$parts[0], (int)($parts[1] ?? 1025)];
  }
  return ['127.0.0.1', 1025];
}

function cw_smtp_expect($fp, int $want): bool {
  $line = '';
  while (($chunk = fgets($fp, 515)) !== false) {
    $line = $chunk;
    if (isset($chunk[3]) && $chunk[3] === ' ') break;
  }
  return $line !== '' && (int)substr($line, 0, 3) === $want;
}

/** 本地发到 Mailpit（无加密、无账号），不走 Gmail。 */
function cw_send_email_mailpit(string $to, string $subject, string $html): bool {
  $sender   = env('SMTP_FROM') ?: 'support@example.com';
  $fromName = env('SMTP_FROM_NAME') ?: 'Dropmap';
  [$host, $port] = cw_local_smtp_addr();

  $fp = @stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, 8);
  if (!$fp) {
    error_log("[mail] Mailpit SMTP {$host}:{$port} failed: $errno $errstr");
    return (bool)cw_save_local_mail_preview($to, $html);
  }
  stream_set_timeout($fp, 8);

  $ok = cw_smtp_expect($fp, 220)
    && fwrite($fp, "EHLO localhost\r\n")
    && cw_smtp_expect($fp, 250)
    && fwrite($fp, "MAIL FROM:<{$sender}>\r\n")
    && cw_smtp_expect($fp, 250)
    && fwrite($fp, "RCPT TO:<{$to}>\r\n")
    && cw_smtp_expect($fp, 250)
    && fwrite($fp, "DATA\r\n")
    && cw_smtp_expect($fp, 354);
  if (!$ok) {
    error_log('[mail] Mailpit SMTP handshake failed');
    fclose($fp);
    return (bool)cw_save_local_mail_preview($to, $html);
  }

  $fromEnc = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
  $subjEnc = '=?UTF-8?B?' . base64_encode($subject) . '?=';
  $raw  = "From: {$fromEnc} <{$sender}>\r\n";
  $raw .= "To: <{$to}>\r\n";
  $raw .= "Reply-To: {$sender}\r\n";
  $raw .= "Subject: {$subjEnc}\r\n";
  $raw .= "MIME-Version: 1.0\r\n";
  $raw .= "Content-Type: text/html; charset=UTF-8\r\n";
  $raw .= "Content-Transfer-Encoding: base64\r\n\r\n";
  $raw .= chunk_split(base64_encode($html));
  $raw = preg_replace('/^\./m', '..', $raw);

  $sent = fwrite($fp, $raw . "\r\n.\r\n") && cw_smtp_expect($fp, 250);
  fwrite($fp, "QUIT\r\n");
  fclose($fp);
  if (!$sent) {
    error_log('[mail] Mailpit SMTP DATA failed');
    return (bool)cw_save_local_mail_preview($to, $html);
  }
  return true;
}

function cw_send_email(string $to, string $subject, string $html): bool {
  if (defined('CW_IS_LOCAL') && CW_IS_LOCAL) {
    return cw_send_email_mailpit($to, $subject, $html);
  }

  $keyFile  = env('GMAIL_SA_JSON') ?: (CW_CONN . '/gmail_service_account.json');
  $sender   = env('SMTP_FROM')      ?: 'support@example.com';
  $fromName = env('SMTP_FROM_NAME') ?: 'Dropmap';
  $scope    = 'https://www.googleapis.com/auth/gmail.send';

  /* ---- 读取 Service Account 密钥 ---- */
  if (!is_readable($keyFile)) {
    error_log('[mail] Gmail service account JSON not found (set GMAIL_SA_JSON); writing local preview');
    return (bool)cw_save_local_mail_preview($to, $html);
  }
  $key = json_decode(file_get_contents($keyFile), true);
  if (!$key || empty($key['private_key']) || empty($key['client_email'])) {
    error_log('[mail] invalid service account json');
    return false;
  }

  /* ---- 生成 JWT，以 $sender 身份请求 Access Token ---- */
  $now = time();
  $header  = base64url_encode(json_encode(['alg'=>'RS256','typ'=>'JWT']));
  $payload = base64url_encode(json_encode([
    'iss'   => $key['client_email'],
    'sub'   => $sender,          // 以这个 Workspace 用户身份发信
    'scope' => $scope,
    'aud'   => 'https://oauth2.googleapis.com/token',
    'iat'   => $now,
    'exp'   => $now + 3600,
  ]));
  $toSign = $header . '.' . $payload;
  if (!openssl_sign($toSign, $sig, $key['private_key'], 'SHA256')) {
    error_log('[mail] JWT signing failed');
    return false;
  }
  $jwt = $toSign . '.' . base64url_encode($sig);

  /* ---- 换取 Access Token ---- */
  $ch = curl_init('https://oauth2.googleapis.com/token');
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query([
      'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
      'assertion'  => $jwt,
    ]),
    CURLOPT_TIMEOUT => 15,
  ]);
  if (function_exists('cw_curl_apply_ca')) cw_curl_apply_ca($ch);
  $resp = json_decode(curl_exec($ch), true);
  curl_close($ch);
  if (empty($resp['access_token'])) {
    error_log('[mail] token error: ' . json_encode($resp));
    return false;
  }
  $token = $resp['access_token'];

  /* ---- 构建 RFC 2822 邮件（Base64url 编码） ---- */
  $fromEnc = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
  $subjEnc = '=?UTF-8?B?' . base64_encode($subject)  . '?=';
  $raw  = "From: {$fromEnc} <{$sender}>\r\n";
  $raw .= "To: <{$to}>\r\n";
  $raw .= "Reply-To: {$sender}\r\n";
  $raw .= "Subject: {$subjEnc}\r\n";
  $raw .= "MIME-Version: 1.0\r\n";
  $raw .= "Content-Type: text/html; charset=UTF-8\r\n";
  $raw .= "Content-Transfer-Encoding: base64\r\n\r\n";
  $raw .= chunk_split(base64_encode($html));
  $encoded = base64url_encode($raw);

  /* ---- 调用 Gmail API 发信 ---- */
  $ch = curl_init('https://gmail.googleapis.com/gmail/v1/users/me/messages/send');
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => json_encode(['raw' => $encoded]),
    CURLOPT_HTTPHEADER     => [
      'Authorization: Bearer ' . $token,
      'Content-Type: application/json',
    ],
    CURLOPT_TIMEOUT => 20,
  ]);
  if (function_exists('cw_curl_apply_ca')) cw_curl_apply_ca($ch);
  $res  = curl_exec($ch);
  $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $err  = curl_error($ch);
  curl_close($ch);

  if ($err || $code >= 400) {
    error_log("[mail] Gmail API error $code $err: $res");
    return false;
  }
  return true;
}

/* Base64url 编码（JWT 和 Gmail API 要求，不同于普通 Base64） */
if (!function_exists('base64url_encode')) {
  function base64url_encode(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
  }
}

/* ============================================================
   以下仅为预览用示例数据；生产环境由 Stripe webhook 传入真实 $order
   ============================================================ */
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {

  $lang = (($_GET['lang'] ?? 'en') === 'zh') ? 'zh' : 'en';
  $type = $_GET['type'] ?? 'purchase';      // purchase | login

  /* 登录邮件预览 */
  if ($type === 'login') {
    echo cw_build_login_email([
      'lang'      => $lang,
      'dashboard' => 'https://example.com/a/9f4c2ab7e1d8436f95c0be7712aa8d3e5471c9026bd8fa13',
    ]);
    exit;
  }

  /* 购买邮件预览 */
  $n = max(1, min(3, (int)($_GET['n'] ?? 1)));

  $demo = [
    ['id'=>'DM-8F3A21','shop'=> 'High Street Takeaway',
     'postcode'=>'SW1A 1AA','radius'=>3,'target'=>'example.com',
     'driver'=>'https://example.com/d/k7m2p9xq4rtb'],
    ['id'=>'DM-9C4E77','shop'=> 'Jade Garden',
     'postcode'=>'W1A 1AA','radius'=>4,'target'=>'example.org',
     'driver'=>'https://example.com/d/w3n8fz5qh1ky'],
    ['id'=>'DM-2D7B10','shop'=> 'Lucky House',
     'postcode'=>'SW1A 2AA','radius'=>2,'target'=>'example.net',
     'driver'=>'https://example.com/d/b9v4tc6mj2xs'],
  ];
  $codes = array_slice($demo, 0, $n);
  foreach ($codes as &$c) {
    // 预览用：外部接口生成二维码图；生产环境换成你自己存的 PNG 地址
    $c['qr_png'] = 'https://api.qrserver.com/v1/create-qr-code/?size=340x340&margin=10&data='
                 . urlencode('https://example.com/s/'.$c['id']);
  }
  unset($c);

  echo cw_build_email([
    'email'     => 'boss@example.com',
    'lang'      => $lang,
    'dashboard' => 'https://example.com/a/9f4c2ab7e1d8436f95c0be7712aa8d3e5471c9026bd8fa13',
    'codes'     => $codes,
    'paid'      => 20 * $n,
    'paid_at'   => date('Y-m-d'),
  ]);
}
