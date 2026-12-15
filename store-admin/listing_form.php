<?php
/** Sell an edition from the master in this store: discount, stock, visibility. */
require __DIR__ . '/../app/bootstrap.php';
boot('store_admin');
$user = require_store_admin();
$sid = (int) $user['store_id'];

$edition = q_one(edition_sql() . ' WHERE e.id = ? AND e.is_archived = 0', [in_int($_GET, 'edition')]);
if (!$edition) { flash('error', 'That edition is not in the book master.'); redirect('store-admin/master.php'); }
$listing = q_one('SELECT * FROM store_listings WHERE store_id = ? AND edition_id = ?', [$sid, (int) $edition['id']]);
$error = '';
$v = ['discount' => $listing['discount'] ?? '0', 'stock' => (string) ($listing['stock'] ?? ''), 'status' => $listing['status'] ?? 'active'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['action'] ?? '') === 'remove' && $listing) {
        q('DELETE FROM store_listings WHERE id = ?', [(int) $listing['id']]);
        log_activity('listing.remove', 'Removed "' . $edition['title'] . '" from the shelf', 'edition', (int) $edition['id']);
        flash('success', 'Removed from your shelf.');
        redirect('store-admin/shelf.php');
    }
    $v = ['discount' => in_str($_POST, 'discount', 20), 'stock' => in_str($_POST, 'stock', 7), 'status' => in_enum($_POST, 'status', ['active', 'inactive'], 'active')];
    $error = save_listing($sid, $edition, $v['discount'], $v['stock'], $v['status']);
    if (!$error) {
        flash('success', ($listing ? 'Updated' : 'Added') . ' "' . $edition['title'] . '" on your shelf.');
        redirect('store-admin/shelf.php');
    }
}

$people = book_contributors([(int) $edition['book_id']])[(int) $edition['book_id']] ?? [];
$cover = edition_covers([(int) $edition['id']])[(int) $edition['id']] ?? placeholder_cover();
$others = q_all(listing_sql('s.name AS store_name') . " JOIN stores s ON s.id = l.store_id
                 WHERE l.edition_id = ? AND l.store_id <> ? AND l.status = 'active' AND s.status = 'active' ORDER BY price LIMIT 5",
                [(int) $edition['id'], $sid]);

$panel = 'store_admin';
$title = $listing ? 'Price & stock' : 'Sell this book';
$subtitle = $edition['title'];
$active = 'shelf';
$back = [url($listing ? 'store-admin/shelf.php' : 'store-admin/master.php'), $listing ? 'My shelf' : 'Book master'];
require APP_ROOT . '/app/views/panel_top.php';
?>
<div class="dash-grid">
  <form method="post" class="card form-card" novalidate>
    <?= csrf_field() ?>
    <div class="line mb">
      <img class="thumb" src="<?= e($cover) ?>" data-fallback="<?= e(placeholder_cover()) ?>" alt="" referrerpolicy="no-referrer">
      <div class="line-main">
        <b><?= e($edition['title']) ?></b>
        <div class="small muted"><?= e(byline($people)) ?></div>
        <div class="small muted"><?= e(edition_line($edition)) ?><?= $edition['isbn13'] ? ' · ISBN ' . e($edition['isbn13']) : '' ?></div>
        <a class="small" href="<?= e(url('store-admin/book_form.php', ['edition' => $edition['id']])) ?>">Book details</a>
      </div>
    </div>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <dl class="kv mb"><dt>MRP (from master)</dt><dd><b><?= e(money($edition['mrp'])) ?></b></dd></dl>
    <div class="grid-2" data-price-calc data-mrp="<?= e((string) $edition['mrp']) ?>">
      <div class="field"><label for="d">Your discount (₹ off MRP)</label>
        <div class="input-prefix"><span>₹</span><input id="d" name="discount" type="text" inputmode="decimal" value="<?= e((string) $v['discount']) ?>" data-discount autofocus></div>
        <p class="hint">Customers pay <b data-price-out><?= e(money(max(0, (float) $edition['mrp'] - (float) $v['discount']))) ?></b></p></div>
      <div class="field"><label for="s">Copies in stock</label>
        <input id="s" name="stock" type="text" inputmode="numeric" maxlength="7" value="<?= e($v['stock']) ?>" placeholder="0" required></div>
    </div>
    <fieldset class="field"><legend>Show in my shop</legend>
      <div class="segmented">
        <label><input type="radio" name="status" value="active" <?= $v['status'] === 'active' ? 'checked' : '' ?>><span>Visible</span></label>
        <label><input type="radio" name="status" value="inactive" <?= $v['status'] !== 'active' ? 'checked' : '' ?>><span>Hidden</span></label>
      </div></fieldset>
    <div class="list-actions">
      <button class="btn btn-primary" type="submit"><?= icon('check') ?> <?= $listing ? 'Save' : 'Add to my shelf' ?></button>
      <a class="btn btn-ghost" href="<?= e(url('store-admin/shelf.php')) ?>">Cancel</a>
    </div>
  </form>
  <aside class="stack">
    <?php if ($listing): ?>
    <form method="post" class="card card-pad" data-confirm="Remove this book from your shelf? It stays in the book master.">
      <?= csrf_field() ?><input type="hidden" name="action" value="remove">
      <h2 class="card-title"><?= icon('trash') ?> Stop selling</h2>
      <p class="small muted">Removes it from your shop only. Past orders are not affected.</p>
      <button class="btn btn-danger" type="submit">Remove from my shelf</button>
    </form>
    <?php endif; ?>
    <section class="card">
      <div class="card-head"><h2>Other stores’ prices</h2></div>
      <?php if (!$others): ?><p class="card-pad muted small">No other store sells this edition yet.</p><?php else: ?>
      <ul class="list"><?php foreach ($others as $o): ?>
        <li class="list-item"><div class="list-main small"><?= e($o['store_name']) ?></div><div class="list-side"><b><?= e(money($o['price'])) ?></b></div></li>
      <?php endforeach; ?></ul><?php endif; ?>
    </section>
  </aside>
</div>
<?php require APP_ROOT . '/app/views/panel_bottom.php';
