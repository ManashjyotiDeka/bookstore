<?php
require __DIR__ . '/../app/bootstrap.php';
boot('public');

// ?productid= is a store listing id (kept from v1 so old links still work)
$l = q_one(listing_sql('c.name AS language_name') . " JOIN stores s ON s.id = l.store_id AND s.status = 'active'
            LEFT JOIN languages c ON c.code = b.language_code
            WHERE l.id = ? AND " . PUBLIC_LISTING_WHERE, [in_int($_GET, 'productid', in_int($_GET, 'id'))]);
if (!$l) abort(404, 'This book is not available in this store any more.');
$store = q_one('SELECT * FROM stores WHERE id = ?', [(int) $l['store_id']]);
$GLOBALS['__STORE_CONTEXT'] = (int) $store['id'];

$images = edition_images((int) $l['edition_id']);
$people = book_contributors([(int) $l['book_id']])[(int) $l['book_id']] ?? [];
$cats = q_all('SELECT c.name FROM book_categories bc JOIN categories c ON c.id = bc.category_id WHERE bc.book_id = ? ORDER BY c.name', [(int) $l['book_id']]);
$stock = (int) $l['stock'];
$maxQty = max(1, min($stock, CART_MAX_QTY));
$inCart = (int) (cart_items((int) $store['id'])[$l['listing_id']] ?? 0);
$disc = min((float) $l['discount'], (float) $l['mrp']);

// Same edition in other stores — the benefit of a shared master
$elsewhere = q_all(listing_sql('s.name AS store_name') . " JOIN stores s ON s.id = l.store_id AND s.status = 'active'
                    WHERE l.edition_id = ? AND l.id <> ? AND " . PUBLIC_LISTING_WHERE . ' AND l.stock > 0 ORDER BY price LIMIT 5',
                   [(int) $l['edition_id'], (int) $l['listing_id']]);
// Other editions of the same work in THIS store
$editions = q_all(listing_sql() . ' WHERE e.book_id = ? AND l.store_id = ? AND l.id <> ? AND ' . PUBLIC_LISTING_WHERE . ' ORDER BY e.publication_year DESC',
                  [(int) $l['book_id'], (int) $store['id'], (int) $l['listing_id']]);
$more = q_all(listing_sql() . ' WHERE l.store_id = ? AND e.book_id <> ? AND ' . PUBLIC_LISTING_WHERE . '
               ORDER BY EXISTS (SELECT 1 FROM book_categories x JOIN book_categories y ON y.category_id = x.category_id
                                 WHERE x.book_id = b.id AND y.book_id = ?) DESC, l.stock > 0 DESC, l.id DESC LIMIT 4',
              [(int) $store['id'], (int) $l['book_id'], (int) $l['book_id']]);
$moreCovers = edition_covers(array_column($more, 'edition_id'));
$morePeople = book_contributors(array_column($more, 'book_id'));

$title = $l['title'];
$metaDesc = $l['description'] ?: $l['title'] . ($people ? ' by ' . byline($people) : '');
$back = [url('public/store.php', ['storeid' => $store['id']]), 'Back to ' . $store['name']];
$bodyClass = 'has-buybar';
require APP_ROOT . '/app/views/public_top.php';
?>
<article class="product">
  <div class="gallery">
    <div class="gallery-track" data-gallery>
      <?php if (!$images): ?><figure><img src="<?= e(placeholder_cover()) ?>" alt=""></figure><?php endif; ?>
      <?php foreach ($images as $i => $img): ?>
        <figure><img src="<?= e(image_src($img)) ?>" data-fallback="<?= e(placeholder_cover()) ?>" alt="<?= e($l['title']) ?> — image <?= $i + 1 ?>" <?= $i ? 'loading="lazy"' : '' ?> referrerpolicy="no-referrer"></figure>
      <?php endforeach; ?>
    </div>
    <?php if (count($images) > 1): ?>
      <div class="gallery-thumbs">
        <?php foreach ($images as $i => $img): ?>
          <a href="#" class="<?= $i === 0 ? 'is-active' : '' ?>" data-gallery-thumb aria-label="Show image <?= $i + 1 ?>"><img src="<?= e(image_src($img)) ?>" data-fallback="<?= e(placeholder_cover()) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"></a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <div class="product-info">
    <h1><?= e($l['title']) ?></h1>
    <?php if ($l['subtitle']): ?><p class="product-author"><?= e($l['subtitle']) ?></p><?php endif; ?>
    <?php if ($people): ?><p class="product-author">by <b><?= e(byline($people)) ?></b></p><?php endif; ?>
    <div class="meta-list">
      <?php foreach ($cats as $c): ?><span class="badge badge-plain"><?= e($c['name']) ?></span><?php endforeach; ?>
      <?php if ($stock <= 0): ?><span class="badge badge-red">Sold out</span>
      <?php elseif ($stock <= 3): ?><span class="badge badge-amber">Only <?= $stock ?> left</span>
      <?php else: ?><span class="badge badge-green">In stock</span><?php endif; ?>
    </div>
    <p class="product-price"><?= e(money($l['price'])) ?>
      <?php if ($disc > 0): ?><span class="price-old">MRP <?= e(money($l['mrp'])) ?></span> <span class="off-tag">Save <?= e(money($disc)) ?> (<?= pct_off((float) $l['mrp'], $disc) ?>%)</span><?php endif; ?></p>
    <?php if ($disc <= 0): ?><p class="small muted">MRP, inclusive of all taxes</p><?php endif; ?>
    <p class="small muted">Sold by <a href="<?= e(url('public/store.php', ['storeid' => $store['id']])) ?>"><?= e($store['name']) ?></a><?= $inCart ? ' · ' . $inCart . ' already in your cart' : '' ?></p>

    <?php if ($stock > 0): ?>
    <form method="post" action="<?= e(url('public/cart.php', ['storeid' => $store['id']])) ?>" class="buy-box buy-sticky">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add"><input type="hidden" name="listing" value="<?= (int) $l['listing_id'] ?>">
      <input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>">
      <div class="qty" data-qty>
        <button type="button" data-step="-1" aria-label="One less">−</button>
        <input type="number" name="quantity" value="1" min="1" max="<?= $maxQty ?>" inputmode="numeric" aria-label="Quantity">
        <button type="button" data-step="1" aria-label="One more">+</button>
      </div>
      <button class="btn btn-accent" type="submit"><?= icon('cart') ?> Add to cart</button>
    </form>
    <?php else: ?>
      <div class="alert alert-warning">Sold out at <?= e($store['name']) ?> right now.<?= $elsewhere ? ' See other stores below.' : '' ?></div>
    <?php endif; ?>

    <section class="product-desc-wrap">
      <h2>Edition details</h2>
      <dl class="kv small">
        <?php if ($l['isbn13']): ?><dt>ISBN</dt><dd class="mono"><?= e(isbn_display($l['isbn13'])) ?></dd><?php endif; ?>
        <?php if ($l['edition_label']): ?><dt>Edition</dt><dd><?= e($l['edition_label']) ?></dd><?php endif; ?>
        <?php if ($l['publisher']): ?><dt>Publisher</dt><dd><?= e($l['publisher']) ?></dd><?php endif; ?>
        <?php if ($l['publication_year']): ?><dt>Published</dt><dd><?= (int) $l['publication_year'] ?></dd><?php endif; ?>
        <?php if ($l['language_name']): ?><dt>Language</dt><dd><?= e($l['language_name']) ?></dd><?php endif; ?>
        <?php if ($l['pages']): ?><dt>Pages</dt><dd><?= (int) $l['pages'] ?></dd><?php endif; ?>
        <?php if ($l['binding']): ?><dt>Binding</dt><dd><?= e(bindings()[$l['binding']] ?? '') ?></dd><?php endif; ?>
        <dt>MRP</dt><dd><?= e(money($l['mrp'])) ?></dd>
      </dl>
    </section>

    <?php if ($editions): ?>
    <section class="product-desc-wrap">
      <h2>Other editions in this store</h2>
      <ul class="lines"><?php foreach ($editions as $o): ?>
        <li class="line"><div class="line-main"><a href="<?= e(url('public/product.php', ['productid' => $o['listing_id']])) ?>"><?= e(edition_line($o) ?: 'Edition') ?></a></div><b><?= e(money($o['price'])) ?></b></li>
      <?php endforeach; ?></ul>
    </section>
    <?php endif; ?>

    <?php if ($elsewhere): ?>
    <section class="product-desc-wrap">
      <h2>Also available at</h2>
      <ul class="lines"><?php foreach ($elsewhere as $o): ?>
        <li class="line"><div class="line-main"><a href="<?= e(url('public/product.php', ['productid' => $o['listing_id']])) ?>"><?= e($o['store_name']) ?></a>
          <?php if ((float) $o['discount'] > 0): ?><span class="off-tag"><?= pct_off((float) $o['mrp'], min((float) $o['discount'], (float) $o['mrp'])) ?>% off</span><?php endif; ?></div>
          <b><?= e(money($o['price'])) ?></b></li>
      <?php endforeach; ?></ul>
      <p class="hint">Each store ships its own orders, so books from different stores go in separate carts.</p>
    </section>
    <?php endif; ?>

    <section class="product-desc-wrap">
      <h2>About this book</h2>
      <?php if ($l['description']): ?>
        <div class="product-desc"><?= nl2br(e($l['description'])) ?></div>
      <?php else: ?>
        <p class="muted">No description has been added yet.</p>
      <?php endif; ?>
      <?php if ($l['notes']): ?><p class="small muted"><b>About this edition:</b> <?= nl2br(e($l['notes'])) ?></p><?php endif; ?>
    </section>
  </div>
</article>

<?php if ($more): ?>
  <h2 class="section-title">More from <?= e($store['name']) ?></h2>
  <ul class="book-grid"><?php foreach ($more as $b) render_book_card($b, $moreCovers[(int) $b['edition_id']] ?? null, byline($morePeople[(int) $b['book_id']] ?? [])); ?></ul>
<?php endif; ?>
<?php require APP_ROOT . '/app/views/public_bottom.php';
