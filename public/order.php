<?php
require __DIR__ . '/../app/bootstrap.php';
boot('public');

$token = preg_replace('/[^a-f0-9]/', '', in_str($_GET, 't', 64));
$order = strlen($token) === 32
    ? q_one('SELECT o.*, ' . ORDER_TOTAL_SQL . ' AS total, s.name AS store_name, s.phone AS store_phone, s.address AS store_address
               FROM orders o LEFT JOIN stores s ON s.id = o.store_id WHERE o.access_token = ?', [$token])
    : null;
if (!$order) {
    abort(404, 'We couldn’t find that order. Sign in with your phone number to see all your orders.');
}
$GLOBALS['__STORE_CONTEXT'] = (int) $order['store_id'];

$customer = auth_user('customer');
$isOwner = ($customer && ((int) $order['customer_id'] === (int) $customer['id'] || $order['delivery_phone'] === $customer['phone']))
        || in_array($token, $_SESSION['my_orders'] ?? [], true);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    if (!$isOwner || $order['status'] !== 'pending') {
        flash('error', 'This order can no longer be cancelled online. Please call the store.');
    } else {
        $err = change_order_status($order, 'cancelled');
        flash($err ? 'error' : 'success', $err ?: 'Your order was cancelled.');
    }
    redirect(url('public/order.php', ['t' => $token]));
}

$items = q_all('SELECT oi.*, e.book_id, e.edition_label, e.publication_year, e.binding, b.title, pb.name AS publisher
                  FROM order_items oi JOIN book_editions e ON e.id = oi.edition_id JOIN books b ON b.id = e.book_id
                  LEFT JOIN publishers pb ON pb.id = e.publisher_id WHERE oi.order_id = ?', [(int) $order['id']]);
$covers = edition_covers(array_column($items, 'edition_id'));
$steps = ['pending' => 'Placed', 'processing' => 'Processing', 'shipped' => 'Shipped', 'completed' => 'Delivered'];
$reached = array_search($order['status'], array_keys($steps), true);
$isNew = isset($_GET['new']);

$title = 'Order ' . order_no((int) $order['id']);
$store = ['id' => $order['store_id'], 'name' => $order['store_name'] ?? 'Store'];
require APP_ROOT . '/app/views/public_top.php';
?>
<?php if ($isNew): ?>
  <section class="card order-hero mb">
    <div class="tick"><?= icon('check') ?></div>
    <h1>Thank you! Order placed.</h1>
    <p class="muted"><?= e($order['store_name']) ?> will call you on <?= e(mask_phone((string) $order['delivery_phone'])) ?> to confirm delivery.</p>
    <p class="small">Bookmark this page to check your order status any time.</p>
  </section>
<?php endif; ?>
<div class="two-pane">
  <section class="card card-pad">
    <div class="card-title"><?= icon('orders') ?> Order <?= e(order_no((int) $order['id'])) ?> <span class="card-title-side"><?= status_badge($order['status']) ?></span></div>
    <p class="small muted">Placed <?= e(fmt_datetime($order['created_at'])) ?></p>
    <?php if ($order['status'] !== 'cancelled'): ?>
      <div class="timeline">
        <?php $i = 0; foreach ($steps as $k => $label): ?>
          <div class="tl-step<?= $reached !== false && $i <= $reached ? ' is-done' : '' ?>"><span class="tl-dot"></span><?= e($label) ?></div>
        <?php $i++; endforeach; ?>
      </div>
    <?php else: ?>
      <div class="alert alert-error">This order was cancelled.</div>
    <?php endif; ?>
    <ul class="lines">
      <?php foreach ($items as $it): ?>
        <li class="line">
          <img class="thumb" src="<?= e($covers[(int) $it['edition_id']] ?? placeholder_cover()) ?>" data-fallback="<?= e(placeholder_cover()) ?>" alt="" loading="lazy" referrerpolicy="no-referrer">
          <div class="line-main"><b class="break"><?= e($it['title']) ?></b>
            <?php if ($ln = edition_line($it)): ?><div class="small muted"><?= e($ln) ?></div><?php endif; ?>
            <div class="small muted"><?= (int) $it['quantity'] ?> × <?= e(money($it['unit_mrp'] - $it['unit_discount'])) ?><?php if ((float) $it['unit_discount'] > 0): ?> <span class="price-old"><?= e(money($it['unit_mrp'])) ?></span><?php endif; ?></div></div>
          <b><?= e(money($it['quantity'] * ($it['unit_mrp'] - $it['unit_discount']))) ?></b>
        </li>
      <?php endforeach; ?>
    </ul>
    <div class="line-total"><span>Total</span><span><?= e(money($order['total'])) ?></span></div>
  </section>
  <aside class="stack sticky-side">
    <section class="card card-pad">
      <h2 class="card-title"><?= icon('pin') ?> Delivery</h2>
      <dl class="kv small"><dt>Name</dt><dd><?= e($order['delivery_name']) ?></dd>
        <dt>Phone</dt><dd><?= e($isOwner ? $order['delivery_phone'] : mask_phone((string) $order['delivery_phone'])) ?></dd>
        <dt>Address</dt><dd><?= $isOwner ? nl2br(e($order['delivery_address'])) : '<span class="muted">Sign in to see</span>' ?></dd></dl>
    </section>
    <section class="card card-pad">
      <h2 class="card-title"><?= icon('store') ?> <?= e($order['store_name']) ?></h2>
      <?php if ($order['store_phone']): ?><a class="btn btn-ghost btn-block" href="tel:<?= e(preg_replace('/[^0-9+]/', '', $order['store_phone'])) ?>"><?= icon('phone') ?> Call <?= e($order['store_phone']) ?></a><?php endif; ?>
      <?php if ($isOwner && $order['status'] === 'pending'): ?>
        <form method="post" data-confirm="Cancel this order?" class="mb">
          <?= csrf_field() ?><input type="hidden" name="action" value="cancel">
          <button class="btn btn-danger btn-block" type="submit">Cancel order</button>
        </form>
      <?php endif; ?>
      <a class="btn btn-primary btn-block" href="<?= e(url('public/store.php', ['storeid' => $order['store_id']])) ?>">Keep shopping</a>
    </section>
  </aside>
</div>
<?php require APP_ROOT . '/app/views/public_bottom.php';
