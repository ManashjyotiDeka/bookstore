<?php
require __DIR__ . '/../app/bootstrap.php';
boot('admin');
$user = require_admin();

$stats = q_one("SELECT
    (SELECT COUNT(*) FROM stores WHERE status='active') AS stores,
    (SELECT COUNT(*) FROM book_editions WHERE is_archived = 0) AS products,
    (SELECT COUNT(*) FROM books) AS works,
    (SELECT COUNT(*) FROM store_listings WHERE status='active') AS listings,
    (SELECT COUNT(*) FROM customers) AS customers,
    (SELECT COUNT(*) FROM orders WHERE status='pending') AS pending,
    (SELECT COUNT(*) FROM orders WHERE created_at >= CURDATE()) AS orders_today,
    (SELECT COALESCE(SUM(oi.quantity * (oi.unit_mrp - oi.unit_discount)),0) FROM orders o JOIN order_items oi ON oi.order_id = o.id
      WHERE o.status <> 'cancelled' AND o.created_at >= CURDATE() - INTERVAL 29 DAY) AS revenue_30,
    (SELECT COUNT(*) FROM access_logs WHERE event IN ('login_failed','login_locked','otp_failed','csrf_failed','csrf_blocked') AND created_at >= NOW() - INTERVAL 1 DAY) AS alerts");

// Page views per day, last 14 days (public storefront)
$daily = [];
for ($i = 13; $i >= 0; $i--) {
    $daily[date('Y-m-d', strtotime("-$i day"))] = ['views' => 0, 'visitors' => 0];
}
foreach (q_all("SELECT DATE(created_at) d, COUNT(*) v, COUNT(DISTINCT visitor) u FROM page_views
                 WHERE area='public' AND created_at >= CURDATE() - INTERVAL 13 DAY GROUP BY DATE(created_at)") as $r) {
    if (isset($daily[$r['d']])) $daily[$r['d']] = ['views' => (int) $r['v'], 'visitors' => (int) $r['u']];
}
$maxViews = max(1, max(array_column($daily, 'views')));
$today = $daily[date('Y-m-d')];

$recentOrders = q_all('SELECT o.id, o.delivery_name, ' . ORDER_TOTAL_SQL . ' AS total, o.status, o.created_at, s.name AS store_name
                         FROM orders o LEFT JOIN stores s ON s.id = o.store_id ORDER BY o.id DESC LIMIT 6');
$activity = q_all('SELECT * FROM activity_logs ORDER BY id DESC LIMIT 8');
$topPages = q_all("SELECT path, COUNT(*) c FROM page_views WHERE area='public' AND created_at >= NOW() - INTERVAL 7 DAY
                    GROUP BY path ORDER BY c DESC LIMIT 6");

$panel = 'admin';
$title = 'Dashboard';
$subtitle = 'Good ' . (date('G') < 12 ? 'morning' : (date('G') < 17 ? 'afternoon' : 'evening')) . ', ' . $user['name'] . '.';
$active = 'dashboard';
$actions = '<a class="btn btn-primary" href="' . e(url('admin/book_form.php')) . '">' . icon('plus') . ' Add a book</a>';
require APP_ROOT . '/app/views/panel_top.php';
?>
<div class="stats">
  <a class="card stat" href="<?= e(url('admin/orders.php', ['status' => 'pending'])) ?>">
    <span class="stat-label"><?= icon('orders') ?> Pending orders</span>
    <span class="stat-value"><?= (int) $stats['pending'] ?></span>
    <span class="stat-foot"><?= (int) $stats['orders_today'] ?> new today</span>
  </a>
  <div class="card stat">
    <span class="stat-label"><?= icon('chart') ?> Sales · 30 days</span>
    <span class="stat-value"><?= e(money($stats['revenue_30'])) ?></span>
    <span class="stat-foot">excluding cancelled</span>
  </div>
  <a class="card stat" href="<?= e(url('admin/master.php')) ?>">
    <span class="stat-label"><?= icon('book') ?> Book master</span>
    <span class="stat-value"><?= number_format((int) $stats['products']) ?></span>
    <span class="stat-foot"><?= number_format((int) $stats['works']) ?> titles · <?= number_format((int) $stats['listings']) ?> listings in <?= (int) $stats['stores'] ?> stores</span>
  </a>
  <a class="card stat" href="<?= e(url('admin/access_logs.php', ['result' => 'failed'])) ?>">
    <span class="stat-label"><?= icon('shield') ?> Security alerts · 24h</span>
    <span class="stat-value"><?= (int) $stats['alerts'] ?></span>
    <span class="stat-foot">failed sign-ins, wrong OTPs, bad tokens</span>
  </a>
</div>

<div class="dash-grid">
  <div class="stack">
    <section class="card">
      <div class="card-head"><h2>Shop visits · 14 days</h2><a class="small" href="<?= e(url('admin/page_views.php')) ?>">Details</a></div>
      <div class="bars" role="img" aria-label="Daily page views for the last 14 days">
        <?php foreach ($daily as $d => $v): ?>
          <div class="bar" title="<?= e(fmt_date($d)) ?>: <?= $v['views'] ?> views, <?= $v['visitors'] ?> visitors">
            <div class="bar-fill<?= $d === date('Y-m-d') ? ' is-today' : '' ?>" data-h="<?= round($v['views'] / $maxViews * 100) ?>"></div>
            <small><?= e(date('j', strtotime($d))) ?></small>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="bars-legend"><span>Today: <b><?= $today['views'] ?></b> views · <b><?= $today['visitors'] ?></b> visitors</span><span><?= number_format((int) $stats['customers']) ?> customers</span></div>
    </section>

    <section class="card">
      <div class="card-head"><h2>Latest orders</h2><a class="small" href="<?= e(url('admin/orders.php')) ?>">All orders</a></div>
      <?php if (!$recentOrders): ?>
        <div class="empty"><?= icon('orders') ?><h3>No orders yet</h3></div>
      <?php else: ?>
      <ul class="list">
        <?php foreach ($recentOrders as $o): ?>
          <li class="list-item">
            <div class="list-main">
              <a class="list-title" href="<?= e(url('admin/order_view.php', ['id' => $o['id']])) ?>"><?= e(order_no((int) $o['id'])) ?> · <?= e($o['delivery_name']) ?></a>
              <div class="list-meta"><span><?= e($o['store_name'] ?? 'Deleted store') ?></span><span><?= e(time_ago($o['created_at'])) ?></span></div>
            </div>
            <div class="list-side"><span class="list-price"><?= e(money($o['total'])) ?></span><?= status_badge($o['status']) ?></div>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
  </div>

  <div class="stack">
    <section class="card">
      <div class="card-head"><h2>Recent activity</h2><a class="small" href="<?= e(url('admin/activity.php')) ?>">View all</a></div>
      <?php if (!$activity): ?>
        <div class="empty"><?= icon('activity') ?><h3>Nothing yet</h3></div>
      <?php else: ?>
      <ul class="list">
        <?php foreach ($activity as $a): ?>
          <li class="list-item">
            <div class="list-main">
              <span class="list-title small"><?= e($a['description'] ?: $a['action']) ?></span>
              <div class="list-meta"><span><?= actor_link($a['actor_type'], $a['actor_id'] !== null ? (int) $a['actor_id'] : null, $a['actor_name']) ?></span><span><?= e(time_ago($a['created_at'])) ?></span></div>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
    <section class="card">
      <div class="card-head"><h2>Top shop pages · 7 days</h2></div>
      <?php if (!$topPages): ?>
        <div class="empty"><?= icon('eye') ?><h3>No visits yet</h3></div>
      <?php else: ?>
      <ul class="list">
        <?php foreach ($topPages as $p): ?>
          <li class="list-item"><div class="list-main mono small break"><?= e($p['path']) ?></div><div class="list-side"><b><?= number_format((int) $p['c']) ?></b></div></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
  </div>
</div>
<?php require APP_ROOT . '/app/views/panel_bottom.php';
