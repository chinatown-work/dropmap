<?php
/**
 * admin/index.php — 超级管理员后台
 * 位置：public/admin/index.php
 *
 * Search accounts, edit QR codes, edit drop counts, audit log.
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/_auth.php';
mysqli_set_charset($conn, 'utf8mb4');

/* ---------- 工具 ---------- */
function admin_log($conn,$action,$type,$id,$old,$new,$note=''){
  $ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
  $now = date('Y-m-d H:i:s');
  mysqli_query($conn, "INSERT INTO admin_log
    (action,target_type,target_id,old_value,new_value,note,ip,created_at) VALUES
    ('".esc($conn,$action)."','".esc($conn,$type)."','".esc($conn,$id)."',
     '".esc($conn,$old)."','".esc($conn,$new)."','".esc($conn,$note)."',
     '".esc($conn,$ip)."','$now')");
}

/* ---------- 处理编辑操作 ---------- */
$msg = '';
if ($_SERVER['REQUEST_METHOD']==='POST' && !empty($_POST['act'])) {
  $act = $_POST['act'];

  if ($act==='edit_code') {
    $cid = esc($conn,$_POST['code_id']);
    $old = mysqli_fetch_assoc(mysqli_query($conn,"SELECT * FROM qrcodes WHERE code_id='$cid'"));
    if ($old) {
      $shop   = esc($conn, trim($_POST['shop']));
      $url    = cw_normalize_target(trim($_POST['target_url'] ?? ''));
      if ($url === '') { $msg = 'Please enter a valid URL or UK phone number'; }
      else {
      $url    = esc($conn,$url);
      $radius = max(1,min(5,(int)$_POST['radius']));
      $email  = esc($conn, trim($_POST['email']));
      $status = in_array($_POST['status'],['active','refunded','disabled'])?$_POST['status']:'active';
      $note   = esc($conn, trim($_POST['admin_note'] ?? ''));
      $istest = !empty($_POST['is_test']) ? 1 : 0;

      mysqli_query($conn,"UPDATE qrcodes SET shop='$shop', target_url='$url',
        radius=$radius, email='$email', status='$status', is_test=$istest, admin_note='$note'
        WHERE code_id='$cid'");

      $changes=[];
      foreach(['shop'=>$_POST['shop'],'target_url'=>$url,'radius'=>$radius,
               'email'=>$_POST['email'],'status'=>$status] as $k=>$v){
        if((string)$old[$k]!==(string)$v) $changes[]="$k: {$old[$k]} → $v";
      }
      if($changes) admin_log($conn,'edit_code','qrcode',$_POST['code_id'],
        json_encode($old,JSON_UNESCAPED_UNICODE), implode('; ',$changes));
      $msg = 'Saved '.h($_POST['code_id']).($changes?' ('.count($changes).' changes)':' (no changes)');
      }
    }
  }

  if ($act==='edit_drop') {
    $did = (int)$_POST['drop_id'];
    $old = mysqli_fetch_assoc(mysqli_query($conn,"SELECT * FROM driver_drops WHERE id=$did"));
    if ($old) {
      $cnt = max(0,(int)$_POST['flyer_count']);
      mysqli_query($conn,"UPDATE driver_drops SET flyer_count=$cnt,
        updated_at='".date('Y-m-d H:i:s')."' WHERE id=$did");
      admin_log($conn,'edit_drop','driver_drop',$did,
        $old['flyer_count'],$cnt,'admin edited flyer count');
      $msg = "Drop #$did: {$old['flyer_count']} → $cnt leaflets";
    }
  }

  if ($act==='refund') {
    $cid = esc($conn,$_POST['code_id']);
    $c = mysqli_fetch_assoc(mysqli_query($conn,"SELECT * FROM qrcodes WHERE code_id='$cid'"));
    $secret = env('STRIPE_SECRET_KEY');

    if (!$c) { $msg = 'QR code not found'; }
    elseif ($c['status']==='refunded') { $msg = 'Already refunded'; }
    elseif (!$secret) { $msg = 'STRIPE_SECRET_KEY is not set'; }
    elseif (empty($c['stripe_session'])) { $msg = 'No Stripe session on this order — refund in the Stripe dashboard'; }
    else {
      /* 1) 用 session id 取 payment_intent */
      $ch = curl_init('https://api.stripe.com/v1/checkout/sessions/'.urlencode($c['stripe_session']));
      curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_USERPWD=>$secret.':',CURLOPT_TIMEOUT=>20]);
      $sess = json_decode(curl_exec($ch), true); curl_close($ch);
      $pi = $sess['payment_intent'] ?? '';

      if (!$pi) { $msg = 'Could not load payment: '.h($sess['error']['message'] ?? 'unknown error'); }
      else {
        /* 2) 部分退款 £20（一个二维码的金额） */
        $ch = curl_init('https://api.stripe.com/v1/refunds');
        curl_setopt_array($ch,[
          CURLOPT_RETURNTRANSFER=>true, CURLOPT_POST=>true,
          CURLOPT_USERPWD=>$secret.':', CURLOPT_TIMEOUT=>25,
          CURLOPT_POSTFIELDS=>http_build_query([
            'payment_intent' => $pi,
            'amount'         => 2000,          // £20，只退这一个码
            'reason'         => 'requested_by_customer',
            'metadata[code_id]' => $c['code_id'],
          ]),
        ]);
        $rf = json_decode(curl_exec($ch), true); curl_close($ch);

        if (!empty($rf['id'])) {
          mysqli_query($conn,"UPDATE qrcodes SET status='refunded' WHERE code_id='$cid'");
          admin_log($conn,'refund','qrcode',$c['code_id'],
            'active','refunded','Stripe refund '.$rf['id'].' · £20');
          $msg = 'Refunded £20 to '.h($c['email']).' (Stripe '.$rf['id'].')';
        } else {
          $msg = 'Refund failed: '.h($rf['error']['message'] ?? 'unknown error');
        }
      }
    }
  }

  if ($act==='delete_account') {
    $em = esc($conn,$_POST['email']);
    $cnt = mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM qrcodes WHERE email='$em'"))[0];
    mysqli_query($conn,"DELETE FROM scans WHERE code_id IN (SELECT code_id FROM qrcodes WHERE email='$em')");
    mysqli_query($conn,"DELETE FROM driver_drops WHERE code_id IN (SELECT code_id FROM qrcodes WHERE email='$em')");
    mysqli_query($conn,"DELETE FROM magic_links WHERE email='$em'");
    mysqli_query($conn,"DELETE FROM qrcodes WHERE email='$em'");
    admin_log($conn,'delete_account','account',$_POST['email'],"$cnt codes",'DELETED','GDPR deletion request');
    $msg = 'Deleted account '.h($_POST['email']).' ('.$cnt.' codes and related data)';
  }
}

/* ---------- 搜索 ---------- */
$q = trim($_GET['q'] ?? '');
$view_email = trim($_GET['email'] ?? '');
$show_log = isset($_GET['log']);
$nav_active = $show_log ? 'log' : 'index.php';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin · Dropmap</title>
<style>
  :root{--bg:#f6f7f9;--ink:#14181f;--muted:#5b6270;--faint:#8b91a0;--line:#e4e4e0;
    --navy:#0b142b;--gold:#f5b301;--red:#b3341f;--ok:#1f9d63}
  *{box-sizing:border-box} html,body{margin:0}
  body{background:var(--bg);color:var(--ink);
    font-family:'Inter','PingFang SC','Microsoft YaHei',system-ui,sans-serif;font-size:14px}
  a{color:var(--navy)}
  .nav{background:var(--navy);color:#fff;padding:14px 22px;display:flex;
    align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;position:sticky;top:0;z-index:10}
  .nav h1{font-size:16px;margin:0;font-weight:700}
  .nav a{color:#aab6d6;text-decoration:none;font-size:13px;margin-left:14px}
  .nav a:hover{color:#fff}
  .nav a.active{color:#fff;font-weight:700}
  .wrap{max-width:1100px;margin:0 auto;padding:24px 18px 60px}

  .searchbar{display:flex;gap:10px;margin-bottom:22px;flex-wrap:wrap}
  .searchbar input{flex:1;min-width:240px;height:46px;font-size:15px;font-family:inherit;
    border:1.5px solid #dcdcd6;border-radius:11px;padding:0 16px;outline:none;background:#fff}
  .searchbar input:focus{border-color:var(--navy)}
  .searchbar button{height:46px;padding:0 24px;background:var(--navy);color:#fff;border:none;
    border-radius:11px;font-size:14px;font-weight:600;cursor:pointer;font-family:inherit}

  .msg{background:#eef8f2;border:1px solid #cfe9db;color:#0f6b3f;border-radius:10px;
    padding:12px 16px;margin-bottom:18px;font-size:13.5px}

  table{width:100%;border-collapse:collapse;background:#fff;border-radius:12px;overflow:hidden;
    box-shadow:0 2px 10px rgba(20,24,31,.05)}
  th{background:#f4f4f0;text-align:left;padding:11px 14px;font-size:12px;
    font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.04em}
  td{padding:12px 14px;border-top:1px solid #f2f2ef;font-size:13.5px;vertical-align:top}
  tr:hover td{background:#fbfbf9}
  .mono{font-family:ui-monospace,Menlo,monospace;font-size:12.5px}
  .sub{color:var(--faint);font-size:12px}

  .badge{display:inline-block;font-size:11px;font-weight:600;border-radius:5px;padding:2px 7px}
  .b-active{background:#eef8f2;color:#0f6b3f}
  .b-refunded{background:#fdf1ee;color:#b3341f}
  .b-disabled{background:#f2f2ef;color:#5b6270}
  .b-test{background:#fff8e8;color:#7a5a00}

  .card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:20px;margin-bottom:18px}
  .card h2{font-size:16px;margin:0 0 14px;font-weight:700}
  .row{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:12px}
  .fld{flex:1;min-width:180px}
  .fld label{display:block;font-size:12px;font-weight:600;color:var(--muted);margin-bottom:5px}
  .fld input,.fld select{width:100%;height:40px;font-size:14px;font-family:inherit;
    border:1.5px solid #dcdcd6;border-radius:9px;padding:0 12px;outline:none;background:#fff}
  .fld input:focus,.fld select:focus{border-color:var(--navy)}
  .btn{height:40px;padding:0 20px;border:none;border-radius:9px;font-size:14px;
    font-weight:600;cursor:pointer;font-family:inherit}
  .btn-save{background:var(--navy);color:#fff}
  .btn-danger{background:#fdf1ee;color:var(--red);border:1.5px solid #f3cfc6}
  .btn-sm{height:32px;padding:0 12px;font-size:12.5px}
  .btn-link{background:var(--gold);color:#3a2c00;text-decoration:none;
    display:inline-flex;align-items:center;height:32px;padding:0 12px;border-radius:8px;
    font-size:12.5px;font-weight:600}

  .empty{text-align:center;padding:50px;color:var(--faint)}
  details summary{cursor:pointer;font-weight:600;font-size:13px;color:var(--muted);padding:6px 0}
</style>
</head>
<body>
<?php require __DIR__ . '/_nav.php'; ?>

<div class="wrap">
<?php if($msg): ?><div class="msg"><?= $msg ?></div><?php endif; ?>

<?php if($show_log): /* ============ 审计日志 ============ */ ?>
  <h2 style="font-size:18px;margin:0 0 16px">Audit log</h2>
  <table>
    <tr><th>Time</th><th>Action</th><th>Target</th><th>Change</th></tr>
    <?php
    $lr = mysqli_query($conn,"SELECT * FROM admin_log ORDER BY id DESC LIMIT 200");
    if(!mysqli_num_rows($lr)) echo '<tr><td colspan="4" class="empty">No entries</td></tr>';
    while($l = mysqli_fetch_assoc($lr)): ?>
    <tr>
      <td class="mono"><?= h(substr($l['created_at'],5,11)) ?></td>
      <td><?= h($l['action']) ?></td>
      <td class="mono"><?= h($l['target_id']) ?><div class="sub"><?= h($l['target_type']) ?></div></td>
      <td style="max-width:400px;word-break:break-all">
        <?= h($l['new_value']) ?>
        <?php if($l['note']): ?><div class="sub"><?= h($l['note']) ?></div><?php endif; ?>
      </td>
    </tr>
    <?php endwhile; ?>
  </table>

<?php elseif($view_email): /* ============ 账户详情 ============ */
  $em = esc($conn,$view_email);
  $cr = mysqli_query($conn,"SELECT * FROM qrcodes WHERE email='$em' ORDER BY created_at DESC");
  $codes=[]; while($c=mysqli_fetch_assoc($cr)) $codes[]=$c;
?>
  <p style="margin:0 0 6px"><a href="index.php">← Back to search</a></p>
  <h2 style="font-size:20px;margin:0 0 4px"><?= h($view_email) ?></h2>
  <p class="sub" style="margin:0 0 20px"><?= count($codes) ?> QR codes</p>

  <?php foreach($codes as $c):
    $cid = esc($conn,$c['code_id']);
    // 统计
    $st = mysqli_fetch_assoc(mysqli_query($conn,
      "SELECT (SELECT COALESCE(SUM(flyer_count),0) FROM driver_drops WHERE code_id='$cid') AS flyers,
              (SELECT COUNT(*) FROM driver_drops WHERE code_id='$cid') AS drops,
              (SELECT COUNT(*) FROM scans WHERE code_id='$cid') AS scans"));
    // 该码的派发记录
    $dr = mysqli_query($conn,"SELECT * FROM driver_drops WHERE code_id='$cid' ORDER BY id DESC LIMIT 20");
  ?>
  <div class="card">
    <h2>
      <?= h($c['shop']) ?>
      <span class="badge b-<?= h($c['status']) ?>"><?= h($c['status']) ?></span>
      <?php if($c['is_test']): ?><span class="badge b-test">test</span><?php endif; ?>
    </h2>
    <p class="sub" style="margin:-8px 0 14px">
      <span class="mono"><?= h($c['code_id']) ?></span> ·
      bought <?= h(substr($c['created_at'],0,16)) ?> ·
      <?= (int)$st['flyers'] ?> leaflets / <?= (int)$st['drops'] ?> drops ·
      <?= (int)$st['scans'] ?> scans
    </p>

    <form method="post">
      <input type="hidden" name="act" value="edit_code">
      <input type="hidden" name="code_id" value="<?= h($c['code_id']) ?>">
      <div class="row">
        <div class="fld"><label>Shop</label>
          <input name="shop" value="<?= h($c['shop']) ?>"></div>
        <div class="fld"><label>Shop postcode (read-only)</label>
          <input value="<?= h($c['postcode']) ?>" disabled></div>
      </div>
      <div class="row">
        <div class="fld" style="flex:2"><label>Target URL or phone</label>
          <input name="target_url" value="<?= h($c['target_url']) ?>"></div>
        <div class="fld" style="max-width:110px"><label>Radius</label>
          <select name="radius">
            <?php for($i=1;$i<=5;$i++): ?>
            <option value="<?= $i ?>" <?= (int)$c['radius']===$i?'selected':'' ?>><?= $i ?> miles</option>
            <?php endfor; ?>
          </select></div>
      </div>
      <div class="row">
        <div class="fld"><label>Owner email (change to transfer)</label>
          <input name="email" value="<?= h($c['email']) ?>"></div>
        <div class="fld" style="max-width:150px"><label>Status</label>
          <select name="status">
            <option value="active"   <?= $c['status']==='active'?'selected':'' ?>>Active</option>
            <option value="refunded" <?= $c['status']==='refunded'?'selected':'' ?>>Refunded</option>
            <option value="disabled" <?= $c['status']==='disabled'?'selected':'' ?>>Disabled</option>
          </select></div>
        <div class="fld" style="max-width:110px"><label>Test order</label>
          <select name="is_test">
            <option value="0" <?= !$c['is_test']?'selected':'' ?>>No</option>
            <option value="1" <?= $c['is_test']?'selected':'' ?>>Yes</option>
          </select></div>
      </div>
      <div class="row">
        <div class="fld"><label>Admin note</label>
          <input name="admin_note" value="<?= h($c['admin_note']) ?>" placeholder="e.g. owner asked to change URL"></div>
      </div>
      <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
        <button class="btn btn-save" type="submit">Save</button>
        <a class="btn-link" href="<?= h($site) ?>/s/<?= h($c['code_id']) ?>" target="_blank">Test scan</a>
        <a class="btn-link" href="<?= h($site) ?>/d/<?= h($c['driver_token']) ?>" target="_blank">Driver page</a>
        <a class="btn-link" href="impersonate.php?email=<?= urlencode($c['email']) ?>" target="_blank">View owner dashboard</a>
        <?php if ($c['status']==='active'): ?>

        <?php endif; ?>
      </div>
    </form>

    <?php if($c['status']!=='refunded' && !empty($c['stripe_session'])): ?>
    <form method="post" style="margin-top:12px;padding-top:12px;border-top:1px solid #f2f2ef"
          onsubmit="return confirmRefund(this,'<?= h($c['code_id']) ?>')">
      <input type="hidden" name="act" value="refund">
      <input type="hidden" name="code_id" value="<?= h($c['code_id']) ?>">
      <button class="btn btn-danger btn-sm" type="submit">Refund £20 via Stripe</button>
      <span class="sub" style="margin-left:10px">Marks the code refunded and writes an audit row</span>
    </form>
    <?php elseif($c['status']==='refunded'): ?>
    <p class="sub" style="margin-top:12px;padding-top:12px;border-top:1px solid #f2f2ef;color:var(--red)">
This order was refunded
    </p>
    <?php endif; ?>

    <?php if(mysqli_num_rows($dr)): ?>
    <details style="margin-top:16px">
      <summary>Drops (<?= mysqli_num_rows($dr) ?>, flyer counts editable)</summary>
      <table style="margin-top:10px">
        <tr><th>Date</th><th>Area</th><th>Count</th><th>Source</th><th></th></tr>
        <?php while($d=mysqli_fetch_assoc($dr)): ?>
        <tr>
          <td class="mono"><?= h($d['drop_date']) ?> <?= h(substr($d['drop_time'],0,5)) ?></td>
          <td class="mono"><?= h($d['postcode_sec'] ?: $d['postcode']) ?></td>
          <td>
            <form method="post" style="display:flex;gap:6px;align-items:center">
              <input type="hidden" name="act" value="edit_drop">
              <input type="hidden" name="drop_id" value="<?= (int)$d['id'] ?>">
              <input name="flyer_count" value="<?= (int)$d['flyer_count'] ?>"
                style="width:80px;height:32px;border:1.5px solid #dcdcd6;border-radius:7px;padding:0 8px;font-family:inherit">
              <button class="btn btn-save btn-sm" type="submit">Save</button>
            </form>
          </td>
          <td class="sub"><?= h($d['source']) ?></td>
          <td class="sub mono">#<?= (int)$d['id'] ?></td>
        </tr>
        <?php endwhile; ?>
      </table>
    </details>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>

  <div class="card" style="border-color:#f3cfc6">
    <h2 style="color:var(--red)">Danger zone</h2>
    <p class="sub" style="margin:0 0 12px">
      Delete every QR, scan, drop and login link for this account. For GDPR erasure. Cannot be undone.
    </p>
    <form method="post" onsubmit="return confirm('Permanently delete all data for <?= h($view_email) ?>? This cannot be undone.')">
      <input type="hidden" name="act" value="delete_account">
      <input type="hidden" name="email" value="<?= h($view_email) ?>">
      <button class="btn btn-danger" type="submit">Delete this account</button>
    </form>
  </div>

<?php else: /* ============ 搜索 / 列表 ============ */ ?>
  <form class="searchbar" method="get">
    <input name="q" value="<?= h($q) ?>" placeholder="Search email / shop / postcode / QR id" autofocus>
    <button type="submit">Search</button>
  </form>

  <?php
  if ($q) {
    $s = esc($conn,$q);
    $sql = "SELECT email, COUNT(*) AS n, MAX(created_at) AS last_buy,
                   GROUP_CONCAT(DISTINCT shop SEPARATOR ' / ') AS shops,
                   GROUP_CONCAT(DISTINCT postcode SEPARATOR ' / ') AS pcs
            FROM qrcodes
            WHERE email LIKE '%$s%' OR shop LIKE '%$s%'
               OR REPLACE(postcode,' ','') LIKE '%".esc($conn,str_replace(' ','',$q))."%'
               OR code_id LIKE '%$s%'
            GROUP BY email ORDER BY last_buy DESC LIMIT 100";
  } else {
    $sql = "SELECT email, COUNT(*) AS n, MAX(created_at) AS last_buy,
                   GROUP_CONCAT(DISTINCT shop SEPARATOR ' / ') AS shops,
                   GROUP_CONCAT(DISTINCT postcode SEPARATOR ' / ') AS pcs
            FROM qrcodes GROUP BY email ORDER BY last_buy DESC LIMIT 100";
  }
  $rs = mysqli_query($conn,$sql);
  ?>
  <table>
    <tr><th>Email</th><th>Shop</th><th>QR codes</th><th>Last purchase</th><th></th></tr>
    <?php if(!mysqli_num_rows($rs)): ?>
      <tr><td colspan="5" class="empty">No matching accounts</td></tr>
    <?php endif; ?>
    <?php while($r=mysqli_fetch_assoc($rs)): ?>
    <tr>
      <td><a href="?email=<?= urlencode($r['email']) ?>"><?= h($r['email']) ?></a></td>
      <td><?= h($r['shops']) ?><div class="sub mono"><?= h($r['pcs']) ?></div></td>
      <td><?= (int)$r['n'] ?></td>
      <td class="mono"><?= h(substr($r['last_buy'],0,10)) ?></td>
      <td><a class="btn-link" href="?email=<?= urlencode($r['email']) ?>">Open</a></td>
    </tr>
    <?php endwhile; ?>
  </table>

  <?php
  /* 总览统计 */
  $tot = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS codes, COUNT(DISTINCT email) AS owners,
            SUM(is_test) AS tests,
            SUM(status='refunded') AS refunded
     FROM qrcodes"));
  ?>
  <div class="card" style="margin-top:22px">
    <h2>Overview</h2>
    <div style="display:flex;gap:28px;flex-wrap:wrap">
      <div><div class="sub">QR codes</div><div style="font-size:26px;font-weight:700"><?= (int)$tot['codes'] ?></div></div>
      <div><div class="sub">Owners</div><div style="font-size:26px;font-weight:700"><?= (int)$tot['owners'] ?></div></div>
      <div><div class="sub">Test orders</div><div style="font-size:26px;font-weight:700;color:#7a5a00"><?= (int)$tot['tests'] ?></div></div>
      <div><div class="sub">Refunded</div><div style="font-size:26px;font-weight:700;color:var(--red)"><?= (int)$tot['refunded'] ?></div></div>
    </div>
  </div>
<?php endif; ?>
</div>
<script>
function confirmRefund(form, codeId){
  const typed = prompt(
    'Refund £20\n\n' +
    'Stripe will send the money back. This cannot be undone.\n\n' +
    'Type the QR code id to confirm:\n' + codeId
  );
  if (typed === null) return false;
  if (typed.trim().toUpperCase() !== codeId.toUpperCase()) {
    alert('Id did not match. Refund cancelled.');
    return false;
  }
  return true;
}
</script>
</body>
</html>
