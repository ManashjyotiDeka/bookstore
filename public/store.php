<?php
require __DIR__ . '/../app/bootstrap.php';
boot('public');

$store = q_one("SELECT * FROM stores WHERE id = ? AND status = 'active'", [in_int($_GET, 'storeid')]);
if (!$store) abort(404, 'This store is not available.');
$sid = (int) $store['id'];
$GLOBALS['__STORE_CONTEXT'] = $sid;

$q = in_str($_GET, 'q', 100);
$cat = in_int($_GET, 'category');
$sort = in_enum($_GET, 'sort', ['newest', 'price_asc', 'price_desc', 'name_asc', 'discount'], 'newest');
$order = ['newest' => 'l.id DESC', 'price_asc' => 'price ASC', 'price_desc' => 'price DESC', 'name_asc' => 'b.title ASC', 'discount' => 'l.discount / NULLIF(e.mrp, 0) DESC'][$sort];

$where = 'l.store_id = ? AND ' . PUBLIC_LISTING_WHERE;
$params = [$sid];
if ($cat) { $where .= ' AND EXISTS (SELECT 1 FROM book_categories bc WHERE bc.book_id = b.id AND bc.category_id = ?)'; $params[] = $cat; }
if ($q !== '') $where .= ' AND ' . master_search_sql($q, $params);
$from = 'FROM store_listings l JOIN book_editions e ON e.id = l.edition_id JOIN books b ON b.id = e.book_id LEFT JOIN publishers p ON p.id = e.publisher_id';
$total = (int) q_val("SELECT COUNT(*) $from WHERE $where", $params);
$pg = paginate($total, 24);
$books = q_all(listing_sql() . " WHERE $where ORDER BY l.stock > 0 DESC, $order LIMIT ? OFFSET ?",
               array_merge($params, [$pg['per'], $pg['offset']]));
$covers = edition_covers(array_column($books, 'edition_id'));
$people = book_contributors(array_column($books, 'book_id'));
$cats = q_all("SELECT c.id, c.name, COUNT(DISTINCT l.id) n FROM categories c JOIN book_categories bc ON bc.category_id = c.id
                JOIN book_editions e ON e.book_id = bc.book_id JOIN store_listings l ON l.edition_id = e.id
                WHERE l.store_id = ? AND " . PUBLIC_LISTING_WHERE . " GROUP BY c.id, c.name ORDER BY c.name", [$sid]);
$allCount = (int) q_val("SELECT COUNT(*) FROM store_listings l JOIN book_editions e ON e.id = l.edition_id WHERE l.store_id = ? AND " . PUBLIC_LISTING_WHERE, [$sid]);

$title = $store['name'];
$metaDesc = $store['description'] ?: 'Order books from ' . $store['name'];
$back = [url('public/index.php'), 'All stores'];
require APP_ROOT . '/app/views/public_top.php';
?>
<header class="store-head">
  <h1><?= e($store['name']) ?></h1>
  <?php if ($store['description']): ?><p><?= nl2br(e($store['description'])) ?></p><?php endif; ?>
  <div class="store-contact">
    <?php if ($store['address']): ?><span><?= icon('pin') ?><?= e($store['address']) ?></span><?php endif; ?>
    <?php if ($store['phone']): ?><span><?= icon('phone') ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $store['phone'])) ?>"><?= e($store['phone']) ?></a></span><?php endif; ?>
  </div>
</header>

<form class="shop-tools" method="get" role="search">
  <input type="hidden" name="storeid" value="<?= $sid ?>">
  <?php if ($cat): ?><input type="hidden" name="category" value="<?= $cat ?>"><?php endif; ?>
  <div class="search"><?= icon('search') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Title, author, publisher, ISBN…" aria-label="Search this store"></div>
  <select name="sort" aria-label="Sort" data-autosubmit>
    <?php foreach (['newest' => 'Newest', 'discount' => 'Best deals', 'price_asc' => 'Price ↑', 'price_desc' => 'Price ↓', 'name_asc' => 'A–Z'] as $k => $l): ?>
      <option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
  </select>
</form>

<?php if ($cats): ?>
<nav class="chips" aria-label="Categories">
  <a class="chip<?= !$cat ? ' is-active' : '' ?>" href="<?= e(current_url_with(['category' => null, 'page' => null])) ?>">All <b><?= $allCount ?></b></a>
  <?php foreach ($cats as $c): ?>
    <a class="chip<?= $cat === (int) $c['id'] ? ' is-active' : '' ?>" href="<?= e(current_url_with(['category' => $c['id'], 'page' => null])) ?>"><?= e($c['name']) ?> <b><?= (int) $c['n'] ?></b></a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>

<?php if ($q !== ''): ?><p class="small muted"><?= number_format($total) ?> result<?= $total === 1 ? '' : 's' ?> for “<?= e($q) ?>” · <a href="<?= e(current_url_with(['q' => null, 'page' => null])) ?>">clear</a></p><?php endif; ?>

<?php if (!$books): ?>
  <div class="card empty"><?= icon('book') ?><h3><?= $q !== '' || $cat ? 'Nothing matches' : 'No books listed yet' ?></h3>
    <p><?= $q !== '' || $cat ? 'Try another word or category.' : 'Please check back soon.' ?></p></div>
<?php else: ?>
  <ul class="book-grid"><?php foreach ($books as $b) render_book_card($b, $covers[(int) $b['edition_id']] ?? null, byline($people[(int) $b['book_id']] ?? [])); ?></ul>
  <?= pagination_links($pg) ?>
<?php endif; ?>
<?php require APP_ROOT . '/app/views/public_bottom.php';
