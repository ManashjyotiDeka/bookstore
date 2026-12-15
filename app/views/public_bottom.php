<?php defined('APP_ROOT') || exit; ?>
</main>
<footer class="shop-footer">
  <p><b><?= e(config('app.name')) ?></b> — <?= e(config('app.tagline')) ?></p>
  <p class="muted">&copy; <?= date('Y') ?> · <a href="<?= e(url('public/index.php')) ?>">All stores</a> · <a href="<?= e(url('store-admin/login.php')) ?>">Seller login</a></p>
</footer>
</body>
</html>
