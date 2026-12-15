<?php
require __DIR__ . '/../app/bootstrap.php';
boot('admin');
$user = require_admin();

$q = in_str($_GET, 'q', 100);
$sort = in_enum($_GET, 'sort', ['recent', 'orders', 'spent', 'login'], 'recent');
$where = '1=1';
$params = [];
if ($q !== '') {
    $digits = preg_replace('/\D/', '', $q);
    $where = '(c.name LIKE ? OR c.email LIKE ? OR c.phone LIKE ?)';
    $params = [like($q), like($q), like($digits !== '' ? $digits : $q)];
}
$order = ['recent' => 'c.id DESC', 'orders' => 'orders DESC, c.id DESC', 'spent' => 'spent DESC, c.id DESC', 'login' => 'c.last_login_at IS NULL, c.last_login_at DESC'][$sort];
$total = (int) q_val("SELECT COUNT(*) FROM customers c WHERE $where", $params);
$pg = paginate($total, 25);
$rows = q_all("SELECT c.*,
        (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id) AS orders,
        (SELECT COALESCE(SUM(oi.quantity * (oi.unit_mrp - oi.unit_discount)),0) FROM orders o JOIN order_items oi ON oi.order_id = o.id WHERE o.customer_id = c.id AND o.status <> 'cancelled') AS spent,
        (SELECT MAX(created_at) FROM page_views v WHERE v.actor_type = 'customer' AND v.actor_id = c.id) AS last_seen
      FROM customers c WHERE $where ORDER BY $order LIMIT ? OFFSET ?", array_merge($params, [$pg['per'], $pg['offset']]));

$panel = 'admin';
$title = 'Customers';
$subtitle = number_format($total) . ' registered shopper' . ($total === 1 ? '' : 's');
$active = 'customers';
require APP_ROOT . '/app/views/panel_top.php';
?>
<form class="toolbar" method="get" role="search">
  <div class="search"><?= icon('search') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Name, phone or email" aria-label="Search customers"></div>
  <div class="filters">
    <select name="sort" data-autosubmit aria-label="Sort">
      <?php foreach (['recent' => 'Newest', 'orders' => 'Most orders', 'spent' => 'Top spenders', 'login' => 'Recently signed in'] as $k => $l): ?>
        <option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-ghost" type="submit"><?= icon('filter') ?> Apply</button>
  </div>
</form>
<section class="card">
  <?php if (!$rows): ?><div class="empty"><?= icon('users') ?><h3>No customers found</h3></div><?php else: ?>
  <ul class="list">
  <?php foreach ($rows as $c): ?>
    <li class="list-item">
      <span class="store-initial" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($c['name'] ?: '#', 0, 1))) ?></span>
      <div class="list-main">
        <a class="list-title" href="<?= e(url('admin/customer_view.php', ['id' => $c['id']])) ?>"><?= e($c['name'] ?: 'Unnamed customer') ?></a>
        <div class="list-meta"><span><?= e($c['phone']) ?></span><?php if ($c['email']): ?><span class="break"><?= e($c['email']) ?></span><?php endif; ?>
          <span>Joined <?= e(fmt_date($c['created_at'])) ?></span><span>Last seen <?= e(time_ago($c['last_seen'] ?? $c['last_login_at'])) ?></span></div>
      </div>
      <div class="list-side"><span class="list-price"><?= e(money($c['spent'])) ?></span><span class="small muted"><?= (int) $c['orders'] ?> order<?= (int) $c['orders'] === 1 ? '' : 's' ?></span>
        <?php if ((int) $c['is_blocked']): ?><span class="badge badge-red">Blocked</span><?php endif; ?></div>
    </li>
  <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
<?= pagination_links($pg) ?>
<?php require APP_ROOT . '/app/views/panel_bottom.php';
