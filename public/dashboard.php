<?php
/**
 * dashboard.php — 老板后台（真实数据版）
 * 卡片：店名 + postcode + 购买日期 + 下载按钮 + 司机链接 + 查看成果
 * 悬停/点击卡片：中央弹出大二维码预览
 * 下载：JS 直接触发浏览器下载，完成后显示红字提示
 */

require_once __DIR__ . '/bootstrap.php';
cw_exit_if_parked();
cw_owner_session_start();
mysqli_set_charset($conn, 'utf8mb4');

$site = cw_site_url();

$res = mysqli_query($conn, "SELECT * FROM qrcodes ORDER BY created_at DESC");
$codes = [];
while ($r = mysqli_fetch_assoc($res)) $codes[] = $r;

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>My dashboard · Dropmap</title>
<link rel="stylesheet" href="/site-nav.css?v=20260912f">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
  :root{
    --bg:#f6f7f9;--card:#fff;--ink:#14181f;--muted:#5b6270;--faint:#8b91a0;
    --line:#e4e4e0;--navy:#0b142b;--navy2:#182a56;--gold:#f5b301;--ok:#1f9d63;
    --sans:'Inter','PingFang SC','Microsoft YaHei',system-ui,sans-serif
  }
  *{box-sizing:border-box} html,body{margin:0}
  body{background:var(--bg);color:var(--ink);font-family:var(--sans);-webkit-font-smoothing:antialiased}

  /* nav */
  .nav{background:#fff;border-bottom:1px solid var(--line);padding:14px 22px;
    display:flex;align-items:center;justify-content:space-between;gap:12px;
    position:sticky;top:0;z-index:20}
  .nav-email{font-size:13px;color:var(--muted);overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:220px}

  .wrap{max-width:900px;margin:0 auto;padding:32px 18px 72px}
  h1{font-size:22px;font-weight:700;margin:0 0 4px;letter-spacing:-.01em}
  .sub{font-size:14px;color:var(--muted);margin:0 0 28px}

  /* 卡片网格 */
  .grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(270px,1fr));gap:18px}

  .qcard{
    background:#fff;border:1.5px solid var(--line);border-radius:18px;
    overflow:hidden;cursor:pointer;transition:border-color .15s,box-shadow .15s;
    position:relative;
  }
  .qcard:hover{border-color:#b9bfcc;box-shadow:0 6px 24px rgba(20,24,31,.08)}

  .qcard-head{padding:18px 18px 14px}
  .qcard-head .shop{font-size:16.5px;font-weight:700;margin:0 0 5px;letter-spacing:-.01em}
  .qcard-head .meta{font-size:12.5px;color:var(--muted);line-height:1.7}
  .qcard-head .meta .pc{font-family:ui-monospace,monospace;font-weight:700;color:var(--ink)}
  .qcard-head .code-id{font-family:ui-monospace,monospace;font-size:11px;color:var(--faint);margin-top:4px}

  .badge{display:inline-flex;align-items:center;gap:4px;font-size:11px;font-weight:600;
    border-radius:6px;padding:2px 8px;margin-top:6px}
  .badge.active{background:#eef8f2;color:#0f6b3f}
  .badge.pending{background:#fff8e8;color:#7a5a00}

  /* 卡片操作区 */
  .qcard-actions{padding:0 14px 16px;display:flex;flex-direction:column;gap:8px}
  .btn{display:flex;align-items:center;justify-content:center;gap:7px;width:100%;height:42px;
    font-family:var(--sans);font-size:13.5px;font-weight:600;border-radius:10px;
    cursor:pointer;text-decoration:none;border:1.5px solid transparent;
    transition:background .15s,box-shadow .15s,border-color .15s}
  .btn:active{transform:translateY(1px)}
  .btn-dl{background:var(--gold);color:#3a2c00;border-color:var(--gold)}
  .btn-dl:hover{filter:brightness(1.05);box-shadow:0 4px 12px rgba(245,179,1,.3)}
  .btn-ghost{background:#fff;color:var(--ink);border-color:var(--line)}
  .btn-ghost:hover{background:#f6f6f2;border-color:#b9bfcc}
  .btn-map{background:var(--navy);color:#fff;border-color:var(--navy)}
  .btn-map:hover{background:var(--navy2);box-shadow:0 4px 12px rgba(11,20,43,.18)}
  .dl-note{display:none;margin-top:8px;font-size:12px;color:#b3341f;font-weight:600;text-align:center;line-height:1.5}

  /* QR 预览遮罩（点击卡片背景区触发） */
  .qr-overlay{position:fixed;inset:0;background:rgba(20,24,31,.6);z-index:50;
    display:flex;align-items:center;justify-content:center;
    opacity:0;pointer-events:none;transition:opacity .2s;padding:20px}
  .qr-overlay.show{opacity:1;pointer-events:auto}
  .qr-box{background:#fff;border-radius:18px;padding:20px;max-width:300px;width:100%;text-align:center;
    box-shadow:0 20px 60px rgba(20,24,31,.28)}
  .qr-box img{width:220px;height:220px;display:block;margin:0 auto 12px;image-rendering:pixelated}
  .qr-box .qr-label{font-size:13px;color:var(--muted)}
  .qr-box .qr-close{margin-top:14px;background:none;border:1.5px solid var(--line);border-radius:9px;
    width:100%;height:40px;font-family:var(--sans);font-size:14px;font-weight:600;cursor:pointer;color:var(--muted)}
  .qr-box .qr-close:hover{background:#f6f6f2}

  /* 空状态 */
  .empty{text-align:center;padding:60px 24px;color:var(--muted)}
  .empty h2{font-size:20px;font-weight:700;color:var(--ink);margin:0 0 10px}
  .empty p{font-size:14px;line-height:1.65;margin:0 0 22px}
  .empty a{display:inline-block;background:var(--navy);color:#fff;text-decoration:none;
    font-weight:700;font-size:15px;border-radius:11px;padding:13px 28px}

  .hint{background:#fffdf5;border:1px solid #f0dfae;border-radius:12px;
    padding:12px 16px;font-size:13px;color:#5c4a12;line-height:1.6;margin-bottom:22px}

  @media(max-width:600px){.grid{grid-template-columns:1fr}.nav-email{display:none}}
</style>
</head>
<body class="is-logged-in">
<nav class="nav">
  <a class="wordmark" href="<?= h($site) ?>">
    <span class="cw-mark" aria-hidden="true">
      <span class="cw-letters">DM</span>
      <span class="cw-mark-dot"></span>
    </span>
    <span class="cw-word">Dropmap</span>
  </a>
  <span class="nav-email"><?= h($_SESSION['email'] ?? '') ?></span>
</nav>

<div class="wrap">
  <h1>My dashboard</h1>
  <p class="sub">Click a card to preview the QR code. After leaflets are dropped, drop data and scans update automatically.</p>

  <?php if (empty($codes)): ?>
  <div class="empty">
    <h2>No QR codes yet</h2>
    <p>After you buy a QR code, your leaflet tracking dashboard will show here.</p>
    <a href="<?= h($site) ?>">Buy a QR code</a>
  </div>
  <?php else: ?>

  <div class="hint">
    💡 After you download the QR code, send it to your printer and put it in the most visible place on the menu. Buy a new QR code for each print run so you can compare batches.
  </div>

  <div class="grid">
    <?php foreach ($codes as $c):
      $qr_url = 'https://api.qrserver.com/v1/create-qr-code/?size=600x600&margin=10&data='
                . urlencode($site . '/s/' . $c['code_id']);
      $driver_url = $site . '/d/' . $c['driver_token'];
      $is_active  = !empty($c['activated_at']);
      $bought_fmt = date('j M Y', strtotime($c['created_at']));
    ?>
    <div class="qcard" onclick="showQR('<?= h($qr_url) ?>','<?= h($c['shop']) ?>','<?= h($c['code_id']) ?>')">
      <div class="qcard-head">
        <p class="shop"><?= h($c['shop']) ?></p>
        <div class="meta">
          <span class="pc"><?= h($c['postcode']) ?></span> ·
          <?= (int)$c['radius'] ?> miles · bought <?= h($bought_fmt) ?>
        </div>
        <div class="code-id"><?= h($c['code_id']) ?></div>
        <span class="badge <?= $is_active ? 'active' : 'pending' ?>">
          <?= $is_active ? '✓ Active' : '⏳ Pending' ?>
        </span>
      </div>

      <div class="qcard-actions" onclick="event.stopPropagation()">
        <button class="btn btn-dl"
          onclick="downloadQR(this,'<?= h($c['code_id']) ?>')">
          ⭳ Download QR code
        </button>
        <a class="btn btn-ghost"
          href="<?= h($driver_url) ?>" target="_blank">
          🚗 Driver drop page
        </a>
        <a class="btn btn-map"
          href="<?= h($site) ?>/heatmap.html?code=<?= h($c['code_id']) ?>" target="_blank">
          📊 View drop results
        </a>
        <div class="dl-note" id="dlnote-<?= h($c['code_id']) ?>">
          ✓ Downloaded. Send this QR file to your printer.
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<!-- QR 预览遮罩 -->
<div class="qr-overlay" id="qrOverlay" onclick="closeQR()">
  <div class="qr-box" onclick="event.stopPropagation()">
    <img id="qrPreviewImg" src="" alt="QR code">
    <div class="qr-label" id="qrPreviewLabel"></div>
    <button class="qr-close" onclick="closeQR()">Close</button>
  </div>
</div>

<script>
/* QR 预览 */
function showQR(url, shop, code) {
  document.getElementById('qrPreviewImg').src = url;
  document.getElementById('qrPreviewLabel').textContent = shop + ' · ' + code;
  document.getElementById('qrOverlay').classList.add('show');
}
function closeQR() {
  document.getElementById('qrOverlay').classList.remove('show');
}
document.addEventListener('keydown', e => { if(e.key==='Escape') closeQR(); });

/* JS 直接下载（不打开新页面） */
async function downloadQR(btn, code) {
  btn.disabled = true;
  const orig = btn.innerHTML;
  btn.innerHTML = 'Downloading…';
  try {
    const resp = await fetch('/qr_download.php?code=' + encodeURIComponent(code));
    if (!resp.ok) throw new Error('server error');
    const blob = await resp.blob();
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = code + '.svg';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(a.href);
    /* 下载成功：显示红字提示 */
    const note = document.getElementById('dlnote-' + code);
    if (note) note.style.display = 'block';
  } catch(e) {
    alert('Download failed. Please try again.');
  }
  btn.disabled = false;
  btn.innerHTML = orig;
}
</script>
</body>
</html>
