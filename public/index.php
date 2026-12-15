<?php
require __DIR__ . '/../app/bootstrap.php';
boot('public');

$q = in_str($_GET, 'q', 100);
$stores = q_all("SELECT s.*, (SELECT COUNT(*) FROM store_listings l JOIN book_editions e ON e.id = l.edition_id WHERE l.store_id = s.id AND " . PUBLIC_LISTING_WHERE . ") AS books
                   FROM stores s WHERE s.status = 'active'" . ($q !== '' ? ' AND (s.name LIKE ? OR s.address LIKE ?)' : '') . ' ORDER BY s.name',
                $q !== '' ? [like($q), like($q)] : []);

$books = [];
$pg = null;
if ($q !== '') {
    $params = [];
    $w = PUBLIC_LISTING_WHERE . " AND s.status = 'active' AND " . master_search_sql($q, $params);
    $join = ' JOIN stores s ON s.id = l.store_id';
    $total = (int) q_val("SELECT COUNT(*) FROM store_listings l JOIN book_editions e ON e.id = l.edition_id JOIN books b ON b.id = e.book_id
                           LEFT JOIN publishers p ON p.id = e.publisher_id $join WHERE $w", $params);
    $pg = paginate($total, 24);
    $books = q_all(listing_sql('s.name AS store_name') . "$join WHERE $w ORDER BY (b.title LIKE ?) DESC, l.stock > 0 DESC, price LIMIT ? OFFSET ?",
                   array_merge($params, [like($q), $pg['per'], $pg['offset']]));
}
$covers = edition_covers(array_column($books, 'edition_id'));
$people = book_contributors(array_column($books, 'book_id'));

$title = $q !== '' ? 'Search: ' . $q : 'Local bookshops';
$metaDesc = config('app.tagline') . '. Order books from bookshops near you.';
require APP_ROOT . '/app/views/public_top.php';
?>
<section class="hero">
  <h1>Books from shops you know.</h1>
  <p>Browse local bookstores, order online, and pick up or get it delivered.</p>
  <form class="search-big" method="get" role="search">
    <?= icon('search') ?>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search any book, author or ISBN…" aria-label="Search books">
  </form>
</section>

<?php if ($q !== ''): ?>
  <h2 class="section-title">Books matching “<?= e($q) ?>” <small><?= number_format($pg['total']) ?> found</small></h2>
  <?php if ($books): ?>
    <ul class="book-grid"><?php foreach ($books as $b) render_book_card($b, $covers[(int) $b['edition_id']] ?? null, byline($people[(int) $b['book_id']] ?? []), true); ?></ul>
    <?= pagination_links($pg) ?>
  <?php else: ?>
    <div class="card empty"><?= icon('search') ?><h3>No books found</h3><p>Try a shorter word or the author’s surname.</p></div>
  <?php endif; ?>
<?php endif; ?>

<h2 class="section-title"><?= $q !== '' ? 'Matching stores' : 'Choose a bookshop' ?> <small><?= count($stores) ?> open</small></h2>
<?php if (!$stores): ?>
  <div class="card empty"><?= icon('store') ?><h3>No stores <?= $q !== '' ? 'match' : 'yet' ?></h3></div>
<?php else: ?>
<div class="store-grid">
  <?php foreach ($stores as $s): ?>
    <a class="card store-card" href="<?= e(url('public/store.php', ['storeid' => $s['id']])) ?>">
      <span class="store-initial" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($s['name'], 0, 1))) ?></span>
      <div class="list-main">
        <h3><?= e($s['name']) ?></h3>
        <?php if ($s['description']): ?><p><?= e(excerpt($s['description'], 140)) ?></p><?php endif; ?>
        <div class="list-meta"><span><?= (int) $s['books'] ?> books</span><?php if ($s['address']): ?><span><?= e(excerpt($s['address'], 50)) ?></span><?php endif; ?></div>
      </div>
    </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php require APP_ROOT . '/app/views/public_bottom.php';
