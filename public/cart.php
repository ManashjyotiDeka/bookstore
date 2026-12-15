<?php
require __DIR__ . '/../app/bootstrap.php';
boot('public');

$sid = in_int($_GET, 'storeid');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $store = q_one("SELECT id, name FROM stores WHERE id = ? AND status = 'active'", [$sid]);
    if (!$store) abort(404, 'Store not available.');
    $act = in_enum($_POST, 'action', ['add', 'update', 'remove', 'clear'], '');
    $pid = in_int($_POST, 'listing', in_int($_POST, 'productid'));
    $back = safe_next(in_str($_POST, 'back', 500), 'public/cart.php?storeid=' . $sid);

    if ($act === 'add' || $act === 'update') {
        $p = q_one("SELECT l.id, b.title AS name, l.stock, l.edition_id FROM store_listings l JOIN book_editions e ON e.id = l.edition_id
                     JOIN books b ON b.id = e.book_id WHERE l.id = ? AND l.store_id = ? AND " . PUBLIC_LISTING_WHERE, [$pid, $sid]);
        if (!$p) {
            flash('error', 'That book is not available.');
            redirect($back);
        }
        $qty = in_int($_POST, 'quantity', 1, 1, CART_MAX_QTY);
        $current = (int) (cart_items($sid)[$pid] ?? 0);
        $new = $act === 'add' ? $current + $qty : $qty;
        $cap = min((int) $p['stock'], CART_MAX_QTY);
        if ($cap <= 0) {
            flash('error', '"' . $p['name'] . '" is sold out.');
            redirect($back);
        }
        if ($new > $cap) {
            $new = $cap;
            flash('warning', 'Only ' . $cap . ' copies of "' . $p['name'] . '" can be ordered.');
        } elseif ($act === 'add') {
            flash('success', 'Added "' . $p['name'] . '" to your cart.');
        }
        $_SESSION['cart'][$sid][$pid] = $new;
        if ($act === 'add' && $current === 0) {
            log_activity('cart.add', 'Added "' . $p['name'] . '" to cart', 'edition', (int) $p['edition_id'], ['qty' => $new], $sid);
        }
        redirect($act === 'add' ? $back : url('public/cart.php', ['storeid' => $sid]));
    }
    if ($act === 'remove') {
        unset($_SESSION['cart'][$sid][$pid]);
        flash('success', 'Removed from cart.');
    }
    if ($act === 'clear') {
        unset($_SESSION['cart'][$sid]);
    }
    redirect(url('public/cart.php', ['storeid' => $sid]));
}

// No store given: list every store that has something in the cart.
if (!$sid) {
    $carts = array_filter($_SESSION['cart'] ?? [], fn($c) => !empty($c));
    if (count($carts) === 1) redirect(url('public/cart.php', ['storeid' => array_key_first($carts)]));
    $names = [];
    if ($carts) {
        [$in, $ps] = in_list(array_map('intval', array_keys($carts)));
        foreach (q_all("SELECT id, name FROM stores WHERE id IN $in", $ps) as $s) $names[(int) $s['id']] = $s['name'];
    }
    $title = 'Your carts';
    require APP_ROOT . '/app/views/public_top.php';
    echo '<h1 class="section-title">Your carts</h1>';
    if (!$carts) {
        echo '<div class="card empty">' . icon('cart') . '<h3>Your cart is empty</h3><p>Find a bookshop and add some books.</p><a class="btn btn-primary" href="' . e(url('public/index.php')) . '">Browse stores</a></div>';
    } else {
        echo '<p class="muted">Each store ships its own order, so you check out per store.</p><div class="store-grid">';
        foreach ($carts as $id => $items) {
            echo '<a class="card store-card" href="' . e(url('public/cart.php', ['storeid' => $id])) . '"><span class="store-initial">' . icon('cart') . '</span><div><h3>'
                . e($names[(int) $id] ?? 'Store') . '</h3><p>' . array_sum($items) . ' item(s)</p></div></a>';
        }
        echo '</div>';
    }
    require APP_ROOT . '/app/views/public_bottom.php';
    exit;
}

$store = q_one("SELECT * FROM stores WHERE id = ? AND status = 'active'", [$sid]);
if (!$store) abort(404, 'Store not available.');
$GLOBALS['__STORE_CONTEXT'] = $sid;
$lines = cart_lines($sid);
$total = array_sum(array_column($lines, 'subtotal'));
$hasShort = (bool) array_filter($lines, fn($l) => $l['short']);

$title = 'Cart';
$back = [url('public/store.php', ['storeid' => $sid]), 'Continue shopping'];
require APP_ROOT . '/app/views/public_top.php';
?>
<h1 class="section-title">Your cart <small><?= e($store['name']) ?></small></h1>
<?php if (!$lines): ?>
  <div class="card empty"><?= icon('cart') ?><h3>Your cart is empty</h3><p>Browse the shelves and tap + on any book.</p>
    <a class="btn btn-primary" href="<?= e(url('public/store.php', ['storeid' => $sid])) ?>">Browse <?= e($store['name']) ?></a></div>
<?php else: ?>
<div class="two-pane">
  <section class="card">
    <?php foreach ($lines as $l): ?>
      <div class="cart-line">
        <img src="<?= e($l['cover']) ?>" data-fallback="<?= e(placeholder_cover()) ?>" alt="" loading="lazy" referrerpolicy="no-referrer">
        <div class="cart-line-main">
          <a class="list-title" href="<?= e(url('public/product.php', ['productid' => $l['listing_id']])) ?>"><?= e($l['title']) ?></a>
          <?php if ($l['byline']): ?><div class="small muted"><?= e($l['byline']) ?></div><?php endif; ?>
          <?php if ($ln = edition_line($l)): ?><div class="small muted"><?= e($ln) ?></div><?php endif; ?>
          <div class="small"><?= e(money($l['price'])) ?> each<?php if ((float) $l['discount'] > 0): ?> <span class="price-old"><?= e(money($l['mrp'])) ?></span><?php endif; ?></div>
          <?php if ($l['short']): ?><div class="field-error">Only <?= (int) $l['stock'] ?> in stock — please reduce the quantity.</div><?php endif; ?>
          <div class="cart-line-row">
            <form method="post" class="qty" data-qty data-qty-submit>
              <?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="listing" value="<?= (int) $l['listing_id'] ?>">
              <button type="button" data-step="-1" aria-label="One less">−</button>
              <input type="number" name="quantity" value="<?= (int) $l['qty'] ?>" min="1" max="<?= max(1, min((int) $l['stock'], CART_MAX_QTY)) ?>" inputmode="numeric" aria-label="Quantity">
              <button type="button" data-step="1" aria-label="One more">+</button>
            </form>
            <b><?= e(money($l['subtotal'])) ?></b>
            <form method="post">
              <?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="listing" value="<?= (int) $l['listing_id'] ?>">
              <button class="link-btn link-danger small" type="submit">Remove</button>
            </form>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </section>
  <aside class="card card-pad sticky-side">
    <div class="summary-row"><span>Items</span><span><?= array_sum(array_column($lines, 'qty')) ?></span></div>
    <?php $saved = array_sum(array_map(fn($x) => $x['qty'] * min((float) $x['discount'], (float) $x['mrp']), $lines)); ?>
    <?php if ($saved > 0): ?><div class="summary-row"><span>MRP total</span><span><?= e(money($total + $saved)) ?></span></div>
      <div class="summary-row off-tag"><span>Store discount</span><span>− <?= e(money($saved)) ?></span></div><?php endif; ?>
    <div class="summary-row summary-total"><span>Total</span><span><?= e(money($total)) ?></span></div>
    <p class="hint">After you order, the store will contact you to confirm delivery and payment.</p>
    <?php if ($hasShort): ?>
      <button class="btn btn-primary btn-block" type="button" disabled>Fix quantities to continue</button>
    <?php else: ?>
      <a class="btn btn-primary btn-block" href="<?= e(url('public/checkout.php', ['storeid' => $sid])) ?>">Checkout</a>
    <?php endif; ?>
  </aside>
</div>
<?php endif; ?>
<?php require APP_ROOT . '/app/views/public_bottom.php';
