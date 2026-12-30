<?php
$cw_href = $cw_href ?? '/';
$cw_extra = $cw_extra ?? '';
?>
<a class="wordmark" href="<?= htmlspecialchars($cw_href, ENT_QUOTES, 'UTF-8') ?>"<?= $cw_extra ? ' '.$cw_extra : '' ?>>
  <span class="cw-mark" aria-hidden="true">
    <span class="cw-letters">DM</span>
    <span class="cw-mark-dot"></span>
  </span>
  <span class="cw-word">Dropmap</span>
</a>
