<?php
/**
 * qr_download.php — 二维码下载代理（绕过浏览器跨域下载限制）
 * 位置：public/qr_download.php
 * GET ?code=DM-XXXX → 检查编号是否存在 → 生成 SVG → 触发下载
 */

require_once __DIR__ . '/bootstrap.php';
cw_exit_if_parked();
mysqli_set_charset($conn, 'utf8mb4');

$code_id = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', $_GET['code'] ?? ''));
$site    = cw_site_url();

if (!$code_id) { http_response_code(400); exit('Invalid request.'); }
$cid = mysqli_real_escape_string($conn, $code_id);
$row = mysqli_fetch_row(mysqli_query($conn, "SELECT 1 FROM qrcodes WHERE code_id='$cid' LIMIT 1"));
if (!$row) { http_response_code(404); exit('Not found.'); }

/* 从 qrserver.com 取 SVG */
$data_url = $site . '/s/' . $code_id;
$svg_url  = 'https://api.qrserver.com/v1/create-qr-code/?format=svg&size=1000x1000&margin=14&data='
           . urlencode($data_url);
$ctx = cw_http_context(['timeout'=>10,'user_agent'=>'dropmap/1.0']);
$svg = @file_get_contents($svg_url, false, $ctx);
if (!$svg) { http_response_code(502); exit('QR generation failed.'); }

header('Content-Type: image/svg+xml');
header('Content-Disposition: attachment; filename="' . $code_id . '.svg"');
header('Cache-Control: no-cache');
echo $svg;
