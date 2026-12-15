<?php
defined('APP_ROOT') || exit;
$tabs = array_filter($nav, fn($n) => $n[3]);
?>
</main>

<nav class="tabbar only-sm" aria-label="Quick navigation">
  <?php foreach ($tabs as $key => [$label, $ic, $href]): ?>
    <a class="tab<?= $active === $key ? ' is-active' : '' ?>" href="<?= e(url($base . $href)) ?>"><?= icon($ic) ?><span><?= e($label) ?></span></a>
  <?php endforeach; ?>
  <button class="tab" type="button" data-drawer-open aria-controls="panel-drawer"><?= icon('menu') ?><span>More</span></button>
</nav>
</body>
</html>
