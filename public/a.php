<?php
/**
 * a.php — 魔法链接登录处理器
 * 位置：public/a.php
 *
 * URL 格式：https://example.com/a.php?t=<48位十六进制token>
 *
 * 流程：
 *   1) 取 ?t= 参数
 *   2) 查 magic_links 表，验证 token 有效且未过期
 *   3) 设置 PHP session（存 email + 过期时间）
 *   4) 跳转到后台
 */

require_once __DIR__ . '/bootstrap.php';
mysqli_set_charset($conn, 'utf8mb4');

$token = preg_replace('/[^a-f0-9]/', '', strtolower($_GET['t'] ?? ''));
$site  = cw_site_url();

function err_page(string $msg, string $site): void {
  $login = htmlspecialchars($site.'/heatmap.html', ENT_QUOTES, 'UTF-8');
  http_response_code(400);
  echo <<<HTML
<!doctype html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Link invalid</title>
<style>body{margin:0;display:flex;flex-direction:column;align-items:center;justify-content:center;
  min-height:100vh;font-family:system-ui,sans-serif;background:#f6f7f9;color:#14181f;text-align:center;padding:24px}
h1{font-size:22px;margin:0 0 10px}p{color:#5b6270;font-size:15px;margin:0 0 20px;max-width:40ch;line-height:1.6}
a{display:inline-block;background:#0b142b;color:#fff;text-decoration:none;border-radius:10px;
  padding:12px 24px;font-weight:700;font-size:15px}</style></head>
<body><h1>This link is expired or invalid</h1>
<p>{$msg}</p>
<a href="{$login}">Send a new login link</a>
</body></html>
HTML;
  exit;
}

if (!$token || strlen($token) !== 48) {
  err_page('This link is not valid. Check that you copied the whole URL from the email.', $site);
}

$t = mysqli_real_escape_string($conn, $token);
$row = mysqli_fetch_assoc(mysqli_query($conn,
  "SELECT email, expires_at FROM magic_links WHERE token='$t' LIMIT 1"));

if (!$row) {
  err_page('We could not find this login link.', $site);
}
if (strtotime($row['expires_at']) < time()) {
  err_page('This link has expired (valid for 7 days). Please request a new one.', $site);
}

/* ---- 设置登录 session ---- */
cw_owner_session_start();
$_SESSION['email']      = $row['email'];
$_SESSION['expires_at'] = $row['expires_at'];

header('Location: ' . cw_owner_heatmap_url());
exit;
