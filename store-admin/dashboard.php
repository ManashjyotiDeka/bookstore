<?php
require __DIR__ . '/../app/bootstrap.php';
boot('store_admin');
$user = require_store_admin();
$sid = (int) $user['store_id'];

$s = q_one("SELECT
    (SELECT COUNT(*) FROM orders WHERE store_id = ? AND status = 'pending') AS pending,
    (SELECT COUNT(*) FROM orders WHERE store_id = ? AND status = 'processing') AS processing,
    (SELECT COUNT(*) FROM orders WHERE store_id = ? AND created_at >= CURDATE()) AS today,
    (SELECT COALESCE(SUM(oi.quantity * (oi.unit_mrp - oi.unit_discount)),0) FROM orders o JOIN order_items oi ON oi.order_id = o.id
      WHERE o.store_id = ? AND o.status <> 'cancelled' AND o.created_at >= CURDATE() - INTERVAL 29 DAY) AS revenue,
    (SELECT COUNT(*) FROM store_listings WHERE store_id = ?) AS products,
    (SELECT COUNT(*) FROM store_listings WHERE store_id = ? AND status = 'active' AND stock = 0) AS out_of_stock,
    (SELECT COUNT(*) FROM page_views WHERE store_id = ? AND area = 'public' AND created_at >= CURDATE() - INTERVAL 6 DAY) AS views",
    [$sid, $sid, $sid, $sid, $sid, $sid, $sid]);
$orders = q_all("SELECT o.*, " . ORDER_TOTAL_SQL . " AS total FROM orders o WHERE o.store_id = ? AND o.status IN ('pending','processing') ORDER BY o.id DESC LIMIT 6", [$sid]);
$low = q_all(listing_sql() . " WHERE l.store_id = ? AND l.status = 'active' AND e.is_archived = 0 AND l.stock <= 3 ORDER BY l.stock, b.title LIMIT 6", [$sid]);
$covers = edition_covers(array_column($low, 'edition_id'));
$mine = (int) q_val('SELECT COUNT(*) FROM book_editions WHERE created_by_store_id = ?', [$sid]);

$panel = 'store_admin';
$title = 'Dashboard';
$subtitle = 'Welcome back, ' . $user['name'] . '.';
$active = 'dashboard';
$actions = '<a class="btn btn-primary" href="' . e(url('store-admin/master.php', ['shelf' => 'off'])) . '">' . icon('plus') . ' Add a book to sell</a>';
require APP_ROOT . '/app/views/panel_top.php';
?>
<div class="stats">
  <a class="card stat" href="<?= e(url('store-admin/orders.php', ['status' => 'pending'])) ?>"><span class="stat-label"><?= icon('orders') ?> New orders</span>
    <span class="stat-value"><?= (int) $s['pending'] ?></span><span class="stat-foot"><?= (int) $s['today'] ?> today · <?= (int) $s['processing'] ?> processing</span></a>
  <div class="card stat"><span class="stat-label"><?= icon('chart') ?> Sales · 30 days</span><span class="stat-value"><?= e(money($s['revenue'])) ?></span></div>
  <a class="card stat" href="<?= e(url('store-admin/shelf.php')) ?>"><span class="stat-label"><?= icon('box') ?> On my shelf</span>
    <span class="stat-value"><?= (int) $s['products'] ?></span><span class="stat-foot"><?= (int) $s['out_of_stock'] ?> out of stock · <?= $mine ?> added to master by you</span></a>
  <div class="card stat"><span class="stat-label"><?= icon('eye') ?> Shop views · 7 days</span><span class="stat-value"><?= number_format((int) $s['views']) ?></span></div>
</div>
<div class="dash-grid">
  <section class="card">
    <div class="card-head"><h2>Orders to handle</h2><a class="small" href="<?= e(url('store-admin/orders.php')) ?>">All orders</a></div>
    <?php if (!$orders): ?><div class="empty"><?= icon('check') ?><h3>All caught up</h3><p>No pending or processing orders.</p></div><?php else: ?>
    <ul class="list"><?php foreach ($orders as $o): ?>
      <li class="list-item"><div class="list-main"><a class="list-title" href="<?= e(url('store-admin/order_view.php', ['id' => $o['id']])) ?>"><?= e(order_no((int) $o['id'])) ?> · <?= e($o['delivery_name']) ?></a>
        <div class="list-meta"><span><?= e($o['delivery_phone']) ?></span><span><?= e(time_ago($o['created_at'])) ?></span></div></div>
        <div class="list-side"><span class="list-price"><?= e(money($o['total'])) ?></span><?= status_badge($o['status']) ?></div></li>
    <?php endforeach; ?></ul><?php endif; ?>
  </section>
  <section class="card">
    <div class="card-head"><h2>Low stock</h2><a class="small" href="<?= e(url('store-admin/shelf.php', ['sort' => 'stock'])) ?>">See all</a></div>
    <?php if (!$low): ?><div class="empty"><?= icon('box') ?><h3>Stock looks good</h3></div><?php else: ?>
    <ul class="list"><?php foreach ($low as $p): ?>
      <li class="list-item"><img class="thumb" src="<?= e($covers[(int) $p['edition_id']] ?? placeholder_cover()) ?>" data-fallback="<?= e(placeholder_cover()) ?>" alt="" loading="lazy" referrerpolicy="no-referrer">
        <div class="list-main"><a class="list-title" href="<?= e(url('store-admin/listing_form.php', ['edition' => $p['edition_id']])) ?>"><?= e($p['title']) ?></a></div>
        <div class="list-side"><span class="badge badge-<?= (int) $p['stock'] <= 0 ? 'red' : 'amber' ?>"><?= (int) $p['stock'] <= 0 ? 'Out' : (int) $p['stock'] . ' left' ?></span></div></li>
    <?php endforeach; ?></ul><?php endif; ?>
  </section>
</div>
<?php require APP_ROOT . '/app/views/panel_bottom.php';
