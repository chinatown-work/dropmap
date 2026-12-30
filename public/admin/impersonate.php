<?php
/**
 * admin/impersonate.php — 管理员查看指定老板的后台
 * 位置：public/admin/impersonate.php
 *
 * 设置一个临时 session（标记 impersonating=true），
 * 跳转到 heatmap.html。前端会显示醒目横幅，
 * 且下载/司机链接等操作不会影响老板的真实数据。
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/_auth.php';
mysqli_set_charset($conn, 'utf8mb4');
session_write_close();

$email = trim($_GET['email'] ?? '');
$site  = cw_site_url();

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { http_response_code(400); exit('Invalid email'); }

/* 确认该邮箱确实存在 */
$em  = mysqli_real_escape_string($conn, $email);
$row = mysqli_fetch_row(mysqli_query($conn, "SELECT 1 FROM qrcodes WHERE email='$em' LIMIT 1"));
if (!$row) { http_response_code(404); exit('No account found for this email'); }

/* 设置老板 session（带 impersonating 标记） */
cw_owner_session_start(3600);
$_SESSION['email']         = $email;
$_SESSION['expires_at']    = date('Y-m-d H:i:s', strtotime('+1 hour'));
$_SESSION['impersonating'] = true;

header('Location: ' . $site . '/heatmap.html');
exit;
