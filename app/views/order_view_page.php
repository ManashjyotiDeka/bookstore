<?php
/** Single order for both panels. Expects $panel, $user, $fixedStore */
defined('APP_ROOT') || exit;
$base = $panel === 'admin' ? 'admin/' : 'store-admin/';

$id = in_int($_GET, 'id');
$sql = 'SELECT o.*, ' . ORDER_TOTAL_SQL . ' AS total, s.name AS store_name, s.phone AS store_phone FROM orders o LEFT JOIN stores s ON s.id = o.store_id WHERE o.id = ?';
$order = $fixedStore ? q_one($sql . ' AND o.store_id = ?', [$id, $fixedStore]) : q_one($sql, [$id]);
if (!$order) {
    if ($fixedStore && $id) {
        log_access('store_admin', (int) $user['id'], $user['username'], 'forbidden', false, "Tried to open order #$id of another store");
    }
    flash('error', 'Order not found.');
    redirect($base . 'orders.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['status'])) {
    $new = in_enum($_POST, 'status', array_keys(order_statuses()), '');
    $err = change_order_status($order, $new);
    flash($err ? 'error' : 'success', $err ?: 'Order status updated to ' . order_statuses()[$new][0] . '.');
    redirect(url($base . 'order_view.php', ['id' => $order['id']]));
}

$items = q_all('SELECT oi.*, e.book_id, e.isbn13, e.edition_label, e.publication_year, e.binding, e.is_archived, b.title, pb.name AS publisher
                   FROM order_items oi JOIN book_editions e ON e.id = oi.edition_id JOIN books b ON b.id = e.book_id
                   LEFT JOIN publishers pb ON pb.id = e.publisher_id WHERE oi.order_id = ?', [(int) $order['id']]);
$covers = edition_covers(array_column($items, 'edition_id'));
$people = book_contributors(array_column($items, 'book_id'));
$history = q_all("SELECT * FROM activity_logs WHERE entity_type = 'order' AND entity_id = ? ORDER BY id DESC LIMIT 20", [(int) $order['id']]);
$customerOrders = $order['customer_id'] ? (int) q_val('SELECT COUNT(*) FROM orders WHERE customer_id = ?', [(int) $order['customer_id']]) : 0;
$waPhone = normalize_phone((string) $order['delivery_phone']);

$title = 'Order ' . order_no((int) $order['id']);
$subtitle = 'Placed ' . fmt_datetime($order['created_at']) . ($panel === 'admin' ? ' · ' . ($order['store_name'] ?? 'Store #' . $order['store_id']) : '');
$active = 'orders';
$back = [url($base . 'orders.php'), 'Orders'];
$actions = status_badge($order['status']);
require APP_ROOT . '/app/views/panel_top.php';
?>
<div class="dash-grid">
  <div class="stack">
    <section class="card card-pad">
      <h2 class="card-title"><?= icon('book') ?> Items</h2>
      <ul class="lines">
        <?php foreach ($items as $it): ?>
          <li class="line">
            <img class="thumb" src="<?= e($covers[(int) $it['edition_id']] ?? placeholder_cover()) ?>" data-fallback="<?= e(placeholder_cover()) ?>" alt="" loading="lazy" referrerpolicy="no-referrer">
            <div class="line-main">
              <b class="break"><?= e($it['title']) ?></b>
              <div class="small muted"><?= e(byline($people[(int) $it['book_id']] ?? [])) ?></div>
              <div class="small muted"><?= e(edition_line($it)) ?><?= $it['isbn13'] ? ' · ISBN ' . e($it['isbn13']) : '' ?></div>
              <div class="small"><?= (int) $it['quantity'] ?> × <?= e(money($it['unit_mrp'] - $it['unit_discount'])) ?>
                <?php if ((float) $it['unit_discount'] > 0): ?><span class="price-old"><?= e(money($it['unit_mrp'])) ?></span><?php endif; ?></div>
            </div>
            <b><?= e(money($it['quantity'] * ($it['unit_mrp'] - $it['unit_discount']))) ?></b>
          </li>
        <?php endforeach; ?>
      </ul>
      <div class="line-total"><span>Total</span><span><?= e(money($order['total'])) ?></span></div>
    </section>

    <section class="card card-pad">
      <h2 class="card-title"><?= icon('activity') ?> Update status</h2>
      <?php if ($order['status'] === 'cancelled'): ?>
        <p class="muted">This order was cancelled and the items were returned to stock. Cancelled orders can’t be reopened.</p>
      <?php else: ?>
      <form method="post" class="stack">
        <?= csrf_field() ?>
        <div class="segmented">
          <?php foreach (order_statuses() as $k => [$label]): ?>
            <label><input type="radio" name="status" value="<?= e($k) ?>" <?= $order['status'] === $k ? 'checked' : '' ?>><span><?= e($label) ?></span></label>
          <?php endforeach; ?>
        </div>
        <p class="hint">Choosing <b>Cancelled</b> puts the books back into stock.</p>
        <button class="btn btn-primary" type="submit" data-confirm="Change the status of this order?"><?= icon('check') ?> Save status</button>
      </form>
      <?php endif; ?>
    </section>
  </div>

  <div class="stack">
    <section class="card card-pad">
      <h2 class="card-title"><?= icon('user') ?> Customer</h2>
      <dl class="kv">
        <dt>Name</dt><dd><?= e($order['delivery_name']) ?></dd>
        <dt>Phone</dt><dd><a href="tel:<?= e($order['delivery_phone']) ?>"><?= e($order['delivery_phone']) ?></a>
          <?php if ($waPhone): ?> · <a href="https://wa.me/91<?= e($waPhone) ?>" target="_blank" rel="noopener">WhatsApp</a><?php endif; ?></dd>
        <?php if ($order['delivery_email']): ?><dt>Email</dt><dd><a href="mailto:<?= e($order['delivery_email']) ?>"><?= e($order['delivery_email']) ?></a></dd><?php endif; ?>
        <dt>Deliver to</dt><dd><?= nl2br(e($order['delivery_address'])) ?></dd>
        <?php if ($order['customer_id']): ?>
          <dt>Account</dt><dd><?= $panel === 'admin'
              ? '<a href="' . e(url('admin/customer_view.php', ['id' => $order['customer_id']])) . '">Customer #' . (int) $order['customer_id'] . '</a>'
              : 'Registered' ?> · <?= $customerOrders ?> order<?= $customerOrders === 1 ? '' : 's' ?></dd>
        <?php else: ?>
          <dt>Account</dt><dd>Guest checkout</dd>
        <?php endif; ?>
      </dl>
    </section>
    <section class="card">
      <div class="card-head"><h2>History</h2></div>
      <?php if (!$history): ?>
        <p class="card-pad muted small">No recorded changes.</p>
      <?php else: ?>
      <ul class="list">
        <?php foreach ($history as $h): ?>
          <li class="list-item"><div class="list-main"><span class="small"><?= e($h['description']) ?></span>
            <div class="list-meta"><span><?= e($h['actor_name'] ?: actor_label($h['actor_type'])) ?></span><span><?= e(fmt_datetime($h['created_at'])) ?></span></div></div></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
  </div>
</div>
<?php require APP_ROOT . '/app/views/panel_bottom.php';
