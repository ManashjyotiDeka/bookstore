<?php
require __DIR__ . '/../app/bootstrap.php';
boot('public');
$me = require_customer();
$cid = (int) $me['id'];
$c = q_one('SELECT * FROM customers WHERE id = ?', [$cid]);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'profile') {
    $name = in_str($_POST, 'name', 150);
    $email = in_str($_POST, 'email', 150);
    $addr = in_str($_POST, 'address', 1000);
    if (mb_strlen($name) < 2) $errors['name'] = 'Enter your name.';
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email.';
    if (!$errors) {
        q('UPDATE customers SET name = ?, email = ?, default_address = ? WHERE id = ?', [$name, $email ?: null, $addr ?: null, $cid]);
        $_SESSION['auth']['customer']['name'] = $name;
        log_activity('customer.profile', 'Updated profile', 'customer', $cid);
        flash('success', 'Profile saved.');
        redirect('public/account.php');
    }
    $c = array_merge($c, ['name' => $name, 'email' => $email, 'default_address' => $addr]);
}

$total = (int) q_val('SELECT COUNT(*) FROM orders WHERE customer_id = ? OR delivery_phone = ?', [$cid, $c['phone']]);
$pg = paginate($total, 10);
$orders = q_all('SELECT o.*, s.name AS store_name, ' . ORDER_QTY_SQL . ' AS qty, ' . ORDER_TOTAL_SQL . ' AS total
                   FROM orders o LEFT JOIN stores s ON s.id = o.store_id
                  WHERE o.customer_id = ? OR o.delivery_phone = ? ORDER BY o.id DESC LIMIT ? OFFSET ?',
                [$cid, $c['phone'], $pg['per'], $pg['offset']]);
$err = fn($k) => isset($errors[$k]) ? '<p class="field-error">' . e($errors[$k]) . '</p>' : '';

$title = 'My account';
$back = [url('public/index.php'), 'Home'];
require APP_ROOT . '/app/views/public_top.php';
?>
<h1 class="section-title">Hello<?= $c['name'] ? ', ' . e($c['name']) : '' ?> <small><?= e($c['phone']) ?></small></h1>
<div class="two-pane">
  <section>
    <h2 class="section-title">Your orders <small><?= $total ?></small></h2>
    <?php if (!$orders): ?>
      <div class="card empty"><?= icon('orders') ?><h3>No orders yet</h3><a class="btn btn-primary" href="<?= e(url('public/index.php')) ?>">Find a bookshop</a></div>
    <?php else: ?>
    <div class="card"><ul class="list">
      <?php foreach ($orders as $o): ?>
        <li class="list-item"><div class="list-main">
          <a class="list-title" href="<?= e(url('public/order.php', ['t' => $o['access_token']])) ?>"><?= e(order_no((int) $o['id'])) ?> · <?= e($o['store_name'] ?? 'Store') ?></a>
          <div class="list-meta"><span><?= e(fmt_date($o['created_at'])) ?></span><span><?= (int) $o['qty'] ?> item<?= (int) $o['qty'] === 1 ? '' : 's' ?></span></div></div>
          <div class="list-side"><span class="list-price"><?= e(money($o['total'])) ?></span><?= status_badge($o['status']) ?></div></li>
      <?php endforeach; ?>
    </ul></div>
    <?= pagination_links($pg) ?>
    <?php endif; ?>
  </section>
  <aside class="stack sticky-side">
    <form method="post" class="card card-pad" novalidate>
      <?= csrf_field() ?><input type="hidden" name="action" value="profile">
      <h2 class="card-title"><?= icon('user') ?> Your details</h2>
      <div class="field<?= isset($errors['name']) ? ' has-error' : '' ?>"><label for="n">Name</label><input id="n" name="name" type="text" maxlength="150" autocomplete="name" value="<?= e($c['name']) ?>"><?= $err('name') ?></div>
      <div class="field<?= isset($errors['email']) ? ' has-error' : '' ?>"><label for="em">Email</label><input id="em" name="email" type="email" maxlength="150" autocomplete="email" value="<?= e($c['email']) ?>"><?= $err('email') ?></div>
      <div class="field"><label for="ad">Default delivery address</label><textarea id="ad" name="address" rows="3" maxlength="1000"><?= e($c['default_address']) ?></textarea></div>
      <button class="btn btn-primary btn-block" type="submit">Save</button>
    </form>
    <form method="post" action="<?= e(url('public/logout.php')) ?>">
      <?= csrf_field() ?><button class="btn btn-ghost btn-block" type="submit"><?= icon('logout') ?> Sign out</button>
    </form>
  </aside>
</div>
<?php require APP_ROOT . '/app/views/public_bottom.php';
