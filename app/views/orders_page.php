<?php
/** Orders list for both panels. Expects $panel, $user, $fixedStore */
defined('APP_ROOT') || exit;
$base = $panel === 'admin' ? 'admin/' : 'store-admin/';

$f = [
    'q'      => in_str($_GET, 'q', 100),
    'status' => in_enum($_GET, 'status', array_merge([''], array_keys(order_statuses())), ''),
    'store'  => $fixedStore ?: in_int($_GET, 'store'),
    'from'   => in_date($_GET, 'from'),
    'to'     => in_date($_GET, 'to'),
];
$where = ['1=1'];
$params = [];
if ($f['store']) { $where[] = 'o.store_id = ?'; $params[] = $f['store']; }
if ($f['from']) { $where[] = 'o.created_at >= ?'; $params[] = $f['from'] . ' 00:00:00'; }
if ($f['to']) { $where[] = 'o.created_at <= ?'; $params[] = $f['to'] . ' 23:59:59'; }
if ($f['q'] !== '') {
    $digits = preg_replace('/\D/', '', $f['q']);
    $where[] = '(o.delivery_name LIKE ? OR o.delivery_phone LIKE ? OR o.delivery_email LIKE ? OR o.id = ?)';
    array_push($params, like($f['q']), like($digits !== '' ? $digits : $f['q']), like($f['q']), $digits !== '' && strlen($digits) <= 9 ? (int) $digits : 0);
}
$baseWhere = implode(' AND ', $where);

// counts per status for the chips (before the status filter)
$counts = [];
foreach (q_all("SELECT o.status, COUNT(*) c FROM orders o WHERE $baseWhere GROUP BY o.status", $params) as $r) {
    $counts[$r['status']] = (int) $r['c'];
}
if ($f['status']) { $where[] = 'o.status = ?'; $params[] = $f['status']; }
$w = implode(' AND ', $where);

$total = (int) q_val("SELECT COUNT(*) FROM orders o WHERE $w", $params);
$pg = paginate($total, 20);
$rows = q_all("SELECT o.*, s.name AS store_name, " . ORDER_QTY_SQL . " AS qty, " . ORDER_TOTAL_SQL . " AS total
                 FROM orders o LEFT JOIN stores s ON s.id = o.store_id
                WHERE $w ORDER BY o.id DESC LIMIT ? OFFSET ?", array_merge($params, [$pg['per'], $pg['offset']]));
$stores = $panel === 'admin' ? q_all('SELECT id, name FROM stores ORDER BY name') : [];

$title = 'Orders';
$subtitle = number_format($total) . ' order' . ($total === 1 ? '' : 's');
$active = 'orders';
require APP_ROOT . '/app/views/panel_top.php';
?>
<nav class="chips" aria-label="Filter by status">
  <a class="chip<?= $f['status'] === '' ? ' is-active' : '' ?>" href="<?= e(current_url_with(['status' => null, 'page' => null])) ?>">All <b><?= array_sum($counts) ?></b></a>
  <?php foreach (order_statuses() as $k => [$label]): ?>
    <a class="chip<?= $f['status'] === $k ? ' is-active' : '' ?>" href="<?= e(current_url_with(['status' => $k, 'page' => null])) ?>"><?= e($label) ?> <b><?= $counts[$k] ?? 0 ?></b></a>
  <?php endforeach; ?>
</nav>

<form class="toolbar" method="get" role="search">
  <?php if ($f['status']): ?><input type="hidden" name="status" value="<?= e($f['status']) ?>"><?php endif; ?>
  <div class="search"><?= icon('search') ?><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Name, phone, email or order no." aria-label="Search orders"></div>
  <div class="filters">
    <?php if ($panel === 'admin'): ?>
      <select name="store" aria-label="Store" data-autosubmit>
        <option value="">All stores</option>
        <?php foreach ($stores as $s): ?><option value="<?= (int) $s['id'] ?>" <?= $f['store'] === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?>
      </select>
    <?php endif; ?>
    <input type="date" name="from" value="<?= e($f['from']) ?>" aria-label="From date">
    <input type="date" name="to" value="<?= e($f['to']) ?>" aria-label="To date">
    <button class="btn btn-ghost" type="submit"><?= icon('filter') ?> Apply</button>
  </div>
</form>

<section class="card">
  <?php if (!$rows): ?>
    <div class="empty"><?= icon('orders') ?><h3>No orders found</h3><p>New orders from the shop will appear here.</p></div>
  <?php else: ?>
  <ul class="list">
    <?php foreach ($rows as $o): ?>
      <li class="list-item">
        <div class="list-main">
          <a class="list-title" href="<?= e(url($base . 'order_view.php', ['id' => $o['id']])) ?>"><?= e(order_no((int) $o['id'])) ?> · <?= e($o['delivery_name']) ?></a>
          <div class="list-meta">
            <span><?= e($o['delivery_phone']) ?></span>
            <span><?= (int) $o['qty'] ?> item<?= (int) $o['qty'] === 1 ? '' : 's' ?></span>
            <?php if ($panel === 'admin'): ?><span><?= e($o['store_name'] ?? 'Store #' . $o['store_id']) ?></span><?php endif; ?>
            <span title="<?= e(fmt_datetime($o['created_at'])) ?>"><?= e(time_ago($o['created_at'])) ?></span>
          </div>
        </div>
        <div class="list-side">
          <span class="list-price"><?= e(money($o['total'])) ?></span>
          <?= status_badge($o['status']) ?>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
<?= pagination_links($pg) ?>
<?php require APP_ROOT . '/app/views/panel_bottom.php';
