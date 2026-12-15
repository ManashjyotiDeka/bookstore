<?php
require __DIR__ . '/../app/bootstrap.php';
boot('admin');
$user = require_admin();

$c = q_one('SELECT * FROM customers WHERE id = ?', [in_int($_GET, 'id')]);
if (!$c) { flash('error', 'Customer not found.'); redirect('admin/customers.php'); }
$cid = (int) $c['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'block') {
    $b = (int) $c['is_blocked'] ? 0 : 1;
    q('UPDATE customers SET is_blocked = ? WHERE id = ?', [$b, $cid]);
    log_activity('customer.' . ($b ? 'block' : 'unblock'), ($b ? 'Blocked' : 'Unblocked') . ' customer ' . ($c['name'] ?: $c['phone']), 'customer', $cid);
    flash('success', $b ? 'Customer blocked. They are signed out and cannot place orders while signed in.' : 'Customer unblocked.');
    redirect(url('admin/customer_view.php', ['id' => $cid]));
}

$tab = in_enum($_GET, 'tab', ['orders', 'visits', 'access', 'activity'], 'orders');
$stats = q_one("SELECT COUNT(*) n, COALESCE(SUM(CASE WHEN o.status <> 'cancelled' THEN " . ORDER_TOTAL_SQL . " END),0) spent FROM orders o WHERE o.customer_id = ? OR o.delivery_phone = ?", [$cid, $c['phone']]);
$visits = (int) q_val("SELECT COUNT(*) FROM page_views WHERE actor_type = 'customer' AND actor_id = ?", [$cid]);

$rows = [];
$pg = null;
if ($tab === 'orders') {
    $total = (int) q_val('SELECT COUNT(*) FROM orders WHERE customer_id = ? OR delivery_phone = ?', [$cid, $c['phone']]);
    $pg = paginate($total, 15);
    $rows = q_all('SELECT o.*, ' . ORDER_TOTAL_SQL . ' AS total, s.name store_name FROM orders o LEFT JOIN stores s ON s.id = o.store_id WHERE o.customer_id = ? OR o.delivery_phone = ? ORDER BY o.id DESC LIMIT ? OFFSET ?', [$cid, $c['phone'], $pg['per'], $pg['offset']]);
} elseif ($tab === 'visits') {
    $pg = paginate($visits, 30);
    $rows = q_all("SELECT * FROM page_views WHERE actor_type = 'customer' AND actor_id = ? ORDER BY id DESC LIMIT ? OFFSET ?", [$cid, $pg['per'], $pg['offset']]);
} elseif ($tab === 'access') {
    $total = (int) q_val("SELECT COUNT(*) FROM access_logs WHERE (actor_type = 'customer' AND actor_id = ?) OR identifier = ?", [$cid, $c['phone']]);
    $pg = paginate($total, 30);
    $rows = q_all("SELECT * FROM access_logs WHERE (actor_type = 'customer' AND actor_id = ?) OR identifier = ? ORDER BY id DESC LIMIT ? OFFSET ?", [$cid, $c['phone'], $pg['per'], $pg['offset']]);
} else {
    $total = (int) q_val("SELECT COUNT(*) FROM activity_logs WHERE actor_type = 'customer' AND actor_id = ?", [$cid]);
    $pg = paginate($total, 30);
    $rows = q_all("SELECT * FROM activity_logs WHERE actor_type = 'customer' AND actor_id = ? ORDER BY id DESC LIMIT ? OFFSET ?", [$cid, $pg['per'], $pg['offset']]);
}

$panel = 'admin';
$title = $c['name'] ?: 'Customer #' . $cid;
$subtitle = $c['phone'] . ' · joined ' . fmt_date($c['created_at']);
$active = 'customers';
$back = [url('admin/customers.php'), 'Customers'];
$actions = '<form method="post" data-confirm="' . ((int) $c['is_blocked'] ? 'Unblock this customer?' : 'Block this customer? They will be signed out.') . '">' . csrf_field()
    . '<input type="hidden" name="action" value="block"><button class="btn ' . ((int) $c['is_blocked'] ? 'btn-ghost' : 'btn-danger') . '" type="submit">'
    . ((int) $c['is_blocked'] ? 'Unblock' : 'Block customer') . '</button></form>';
require APP_ROOT . '/app/views/panel_top.php';
?>
<div class="stats">
  <div class="card stat"><span class="stat-label">Orders</span><span class="stat-value"><?= (int) $stats['n'] ?></span></div>
  <div class="card stat"><span class="stat-label">Total spent</span><span class="stat-value"><?= e(money($stats['spent'])) ?></span></div>
  <div class="card stat"><span class="stat-label">Pages visited</span><span class="stat-value"><?= number_format($visits) ?></span></div>
  <div class="card stat"><span class="stat-label">Last sign-in</span><span class="stat-value small"><?= e($c['last_login_at'] ? time_ago($c['last_login_at']) : 'Never') ?></span></div>
</div>
<section class="card card-pad mb">
  <dl class="kv"><dt>Email</dt><dd><?= e($c['email'] ?: '—') ?></dd><dt>Saved address</dt><dd><?= nl2br(e($c['default_address'] ?: '—')) ?></dd>
    <dt>Status</dt><dd><?= (int) $c['is_blocked'] ? '<span class="badge badge-red">Blocked</span>' : '<span class="badge badge-green">Active</span>' ?></dd></dl>
</section>
<nav class="chips" aria-label="Customer sections">
  <?php foreach (['orders' => 'Orders', 'visits' => 'Pages visited', 'access' => 'Sign-ins & OTP', 'activity' => 'Activity'] as $k => $l): ?>
    <a class="chip<?= $tab === $k ? ' is-active' : '' ?>" href="<?= e(url('admin/customer_view.php', ['id' => $cid, 'tab' => $k])) ?>"><?= e($l) ?></a>
  <?php endforeach; ?>
</nav>
<section class="card">
<?php if ($tab === 'orders'): ?>
  <?php if (!$rows): ?><div class="empty"><?= icon('orders') ?><h3>No orders</h3></div><?php else: ?>
  <ul class="list"><?php foreach ($rows as $o): ?>
    <li class="list-item"><div class="list-main"><a class="list-title" href="<?= e(url('admin/order_view.php', ['id' => $o['id']])) ?>"><?= e(order_no((int) $o['id'])) ?> · <?= e($o['store_name'] ?? 'Store #' . $o['store_id']) ?></a>
      <div class="list-meta"><span><?= e(fmt_datetime($o['created_at'])) ?></span></div></div>
      <div class="list-side"><span class="list-price"><?= e(money($o['total'])) ?></span><?= status_badge($o['status']) ?></div></li>
  <?php endforeach; ?></ul><?php endif; ?>
<?php elseif ($tab === 'visits'): render_pageview_table($rows);
elseif ($tab === 'access'): render_access_table($rows);
else: render_activity_table($rows, store_name_map()); endif; ?>
</section>
<?= $pg ? pagination_links($pg) : '' ?>
<?php require APP_ROOT . '/app/views/panel_bottom.php';
