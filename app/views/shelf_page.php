<?php
/**
 * Store shelf = the store's listings. Store admins manage their own;
 * the system admin can browse every store's shelf (read-only).
 * Expects $panel, $user, $fixedStore.
 */
defined('APP_ROOT') || exit;
$isAdmin = $panel === 'admin';

if (!$isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $l = q_one(listing_sql() . ' WHERE l.id = ? AND l.store_id = ?', [in_int($_POST, 'listing_id'), $fixedStore]);
    $act = in_enum($_POST, 'action', ['remove', 'toggle'], '');
    if (!$l) {
        flash('error', 'Listing not found.');
    } elseif ($act === 'remove') {
        q('DELETE FROM store_listings WHERE id = ?', [(int) $l['listing_id']]);
        log_activity('listing.remove', 'Removed "' . $l['title'] . '" from the shelf', 'edition', (int) $l['edition_id']);
        flash('success', '"' . $l['title'] . '" removed from your shelf. It stays in the book master.');
    } elseif ($act === 'toggle') {
        $new = $l['listing_status'] === 'active' ? 'inactive' : 'active';
        q('UPDATE store_listings SET status = ? WHERE id = ?', [$new, (int) $l['listing_id']]);
        log_activity('listing.' . ($new === 'active' ? 'show' : 'hide'), ($new === 'active' ? 'Showing' : 'Hid') . ' "' . $l['title'] . '" in the shop', 'edition', (int) $l['edition_id']);
        flash('success', '"' . $l['title'] . '" is now ' . ($new === 'active' ? 'visible in your shop.' : 'hidden from customers.'));
    }
    redirect(safe_next(in_str($_POST, 'back', 500), 'store-admin/shelf.php'));
}

$f = [
    'q'      => in_str($_GET, 'q', 100),
    'store'  => $fixedStore ?: in_int($_GET, 'store'),
    'status' => in_enum($_GET, 'status', ['', 'active', 'inactive', 'low', 'out', 'discounted'], ''),
    'sort'   => in_enum($_GET, 'sort', ['new', 'title', 'price', 'stock'], 'new'),
];
$where = ['e.is_archived = 0'];
$params = [];
if ($f['store']) { $where[] = 'l.store_id = ?'; $params[] = $f['store']; }
if ($f['q'] !== '') $where[] = master_search_sql($f['q'], $params);
if ($f['status'] === 'active' || $f['status'] === 'inactive') { $where[] = 'l.status = ?'; $params[] = $f['status']; }
if ($f['status'] === 'low') $where[] = 'l.stock BETWEEN 1 AND 3';
if ($f['status'] === 'out') $where[] = 'l.stock = 0';
if ($f['status'] === 'discounted') $where[] = 'l.discount > 0';
$order = ['new' => 'l.id DESC', 'title' => 'b.title', 'price' => 'price', 'stock' => 'l.stock, b.title'][$f['sort']];
$w = implode(' AND ', $where);
$from = 'FROM store_listings l JOIN book_editions e ON e.id = l.edition_id JOIN books b ON b.id = e.book_id LEFT JOIN publishers p ON p.id = e.publisher_id';
$total = (int) q_val("SELECT COUNT(*) $from WHERE $w", $params);
$pg = paginate($total, 20);
$rows = q_all(listing_sql('s.name AS store_name') . " JOIN stores s ON s.id = l.store_id WHERE $w ORDER BY $order LIMIT ? OFFSET ?",
              array_merge($params, [$pg['per'], $pg['offset']]));
$covers = edition_covers(array_column($rows, 'edition_id'));
$people = book_contributors(array_column($rows, 'book_id'));
$stores = $isAdmin ? q_all('SELECT id, name FROM stores ORDER BY name') : [];

$title = $isAdmin ? 'Store shelves' : 'My shelf';
$subtitle = number_format($total) . ' book' . ($total === 1 ? '' : 's') . ($isAdmin ? ' listed by stores' : ' you sell');
$active = $isAdmin ? 'shelves' : 'shelf';
$actions = $isAdmin ? '' : '<a class="btn btn-primary" href="' . e(url('store-admin/master.php', ['shelf' => 'off'])) . '">' . icon('plus') . ' Add from book master</a>';
require APP_ROOT . '/app/views/panel_top.php';
?>
<form class="toolbar" method="get" role="search">
  <div class="search"><?= icon('search') ?><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Title, author, publisher or ISBN" aria-label="Search shelf"></div>
  <div class="filters">
    <?php if ($isAdmin): ?>
      <select name="store" aria-label="Store" data-autosubmit><option value="">All stores</option>
        <?php foreach ($stores as $s): ?><option value="<?= (int) $s['id'] ?>" <?= $f['store'] === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select>
    <?php endif; ?>
    <select name="status" aria-label="Status" data-autosubmit>
      <?php foreach (['' => 'All', 'active' => 'Visible in shop', 'inactive' => 'Hidden', 'discounted' => 'With discount', 'low' => 'Low stock (1–3)', 'out' => 'Out of stock'] as $k => $l): ?>
        <option value="<?= $k ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
    </select>
    <select name="sort" aria-label="Sort" data-autosubmit>
      <?php foreach (['new' => 'Recently listed', 'title' => 'Title A–Z', 'price' => 'Price', 'stock' => 'Lowest stock'] as $k => $l): ?>
        <option value="<?= $k ?>" <?= $f['sort'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-ghost" type="submit"><?= icon('filter') ?> Apply</button>
  </div>
</form>
<section class="card">
<?php if (!$rows): ?>
  <div class="empty"><?= icon('box') ?><h3><?= $total === 0 && $f['q'] === '' && !$f['status'] ? 'Your shelf is empty' : 'Nothing matches' ?></h3>
    <?php if (!$isAdmin): ?><p>Find books in the shared master and set your discount and stock.</p>
    <a class="btn btn-primary" href="<?= e(url('store-admin/master.php')) ?>"><?= icon('book') ?> Open book master</a><?php endif; ?></div>
<?php else: ?>
  <ul class="list">
  <?php foreach ($rows as $r): $stock = (int) $r['stock']; ?>
    <li class="list-item">
      <img class="thumb" src="<?= e($covers[(int) $r['edition_id']] ?? placeholder_cover()) ?>" data-fallback="<?= e(placeholder_cover()) ?>" alt="" loading="lazy" referrerpolicy="no-referrer">
      <div class="list-main">
        <a class="list-title" href="<?= e($isAdmin ? url('admin/book_form.php', ['edition' => $r['edition_id']]) : url('store-admin/listing_form.php', ['edition' => $r['edition_id']])) ?>"><?= e($r['title']) ?></a>
        <div class="list-meta">
          <?php if ($by = byline($people[(int) $r['book_id']] ?? [])): ?><span>by <?= e($by) ?></span><?php endif; ?>
          <?php if ($ln = edition_line($r)): ?><span><?= e($ln) ?></span><?php endif; ?>
          <?php if ($isAdmin): ?><span><?= e($r['store_name']) ?></span><?php endif; ?>
        </div>
        <?php if ($r['description']): ?><p class="list-desc"><?= e(excerpt($r['description'], 180)) ?></p><?php endif; ?>
        <?php if (!$isAdmin): ?>
        <div class="list-actions">
          <a class="btn btn-ghost btn-sm" href="<?= e(url('store-admin/listing_form.php', ['edition' => $r['edition_id']])) ?>"><?= icon('edit') ?> Price &amp; stock</a>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="listing_id" value="<?= (int) $r['listing_id'] ?>">
            <input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>">
            <button class="btn btn-ghost btn-sm" type="submit"><?= $r['listing_status'] === 'active' ? 'Hide' : 'Show' ?></button></form>
          <form method="post" data-confirm="Remove &quot;<?= e($r['title']) ?>&quot; from your shelf? It stays in the book master.">
            <?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="listing_id" value="<?= (int) $r['listing_id'] ?>">
            <input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>">
            <button class="btn btn-danger btn-sm" type="submit"><?= icon('trash') ?> Remove</button></form>
        </div>
        <?php endif; ?>
      </div>
      <div class="list-side">
        <span class="list-price"><?= e(money($r['price'])) ?></span>
        <?php if ((float) $r['discount'] > 0): ?><span class="small"><span class="price-old"><?= e(money($r['mrp'])) ?></span> <span class="off-tag"><?= e(money($r['discount'])) ?> off</span></span>
        <?php else: ?><span class="small muted">MRP</span><?php endif; ?>
        <?php if ($stock <= 0): ?><span class="badge badge-red">Out of stock</span>
        <?php elseif ($stock <= 3): ?><span class="badge badge-amber"><?= $stock ?> left</span>
        <?php else: ?><span class="badge badge-grey"><?= $stock ?> in stock</span><?php endif; ?>
        <?php if ($r['listing_status'] !== 'active'): ?><span class="badge badge-plain">Hidden</span><?php endif; ?>
      </div>
    </li>
  <?php endforeach; ?>
  </ul>
<?php endif; ?>
</section>
<?= pagination_links($pg) ?>
<?php require APP_ROOT . '/app/views/panel_bottom.php';
