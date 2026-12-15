<?php
/**
 * Book master browser for both panels. One row per EDITION.
 * Expects $panel, $user. Store admins see "Sell this" / "On your shelf";
 * the system admin can delete or archive.
 */
defined('APP_ROOT') || exit;
$isAdmin = $panel === 'admin';
$base = $isAdmin ? 'admin/' : 'store-admin/';
$myStore = $isAdmin ? null : (int) $user['store_id'];

/* ---- admin: delete / archive / restore ---- */
if ($isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $ed = q_one(edition_sql() . ' WHERE e.id = ?', [in_int($_POST, 'edition_id')]);
    $act = in_enum($_POST, 'action', ['delete', 'restore'], '');
    if (!$ed) {
        flash('error', 'Edition not found.');
    } elseif ($act === 'delete') {
        $r = admin_delete_edition($ed);
        flash('success', $r === 'deleted'
            ? '"' . $ed['title'] . '" was deleted from the master.'
            : '"' . $ed['title'] . '" has been sold before, so it was archived (hidden everywhere) instead of deleted. Order history is kept.');
    } elseif ($act === 'restore') {
        q('UPDATE book_editions SET is_archived = 0 WHERE id = ?', [(int) $ed['id']]);
        log_activity('master.restore', 'Restored archived "' . $ed['title'] . '"', 'edition', (int) $ed['id']);
        flash('success', '"' . $ed['title'] . '" is back in the master. Stores can list it again.');
    }
    redirect(safe_next(in_str($_POST, 'back', 500), $base . 'master.php'));
}

/* ---- filters ---- */
$f = [
    'q'        => in_str($_GET, 'q', 100),
    'category' => in_int($_GET, 'category'),
    'language' => in_str($_GET, 'language', 3),
    'owner'    => in_enum($_GET, 'owner', ['', 'mine', 'admin', 'stores'], ''),
    'shelf'    => in_enum($_GET, 'shelf', ['', 'on', 'off'], ''),
    'archived' => $isAdmin && in_enum($_GET, 'archived', ['', '1'], '') === '1',
    'sort'     => in_enum($_GET, 'sort', ['new', 'title', 'mrp', 'year'], 'new'),
];
$where = ['e.is_archived = ' . ($f['archived'] ? '1' : '0')];
$params = [];
if ($f['q'] !== '') $where[] = master_search_sql($f['q'], $params);
if ($f['category']) { $where[] = 'EXISTS (SELECT 1 FROM book_categories bc WHERE bc.book_id = b.id AND bc.category_id = ?)'; $params[] = $f['category']; }
if ($f['language'] !== '') { $where[] = 'b.language_code = ?'; $params[] = $f['language']; }
if ($f['owner'] === 'mine' && $myStore) { $where[] = '(e.created_by_store_id = ? OR b.created_by_store_id = ?)'; array_push($params, $myStore, $myStore); }
if ($f['owner'] === 'admin') $where[] = 'e.created_by_store_id IS NULL';
if ($f['owner'] === 'stores') $where[] = 'e.created_by_store_id IS NOT NULL';
if ($myStore && $f['shelf'] === 'on') { $where[] = 'EXISTS (SELECT 1 FROM store_listings x WHERE x.edition_id = e.id AND x.store_id = ?)'; $params[] = $myStore; }
if ($myStore && $f['shelf'] === 'off') { $where[] = 'NOT EXISTS (SELECT 1 FROM store_listings x WHERE x.edition_id = e.id AND x.store_id = ?)'; $params[] = $myStore; }
$order = ['new' => 'e.id DESC', 'title' => 'b.title, e.publication_year DESC', 'mrp' => 'e.mrp', 'year' => 'e.publication_year DESC, b.title'][$f['sort']];
$w = implode(' AND ', $where);
$from = 'FROM book_editions e JOIN books b ON b.id = e.book_id LEFT JOIN publishers p ON p.id = e.publisher_id';

$total = (int) q_val("SELECT COUNT(*) $from WHERE $w", $params);
$pg = paginate($total, 20);
$rows = q_all(edition_sql("(SELECT COUNT(*) FROM store_listings sl WHERE sl.edition_id = e.id AND sl.status = 'active') AS sellers,
                           (SELECT COUNT(*) FROM book_editions e2 WHERE e2.book_id = e.book_id) AS edition_count"
                           . ($myStore ? ', ml.id AS my_listing, ml.discount AS my_discount, ml.stock AS my_stock, ml.status AS my_status' : ''))
              . ($myStore ? ' LEFT JOIN store_listings ml ON ml.edition_id = e.id AND ml.store_id = ' . $myStore : '')
              . " WHERE $w ORDER BY $order LIMIT ? OFFSET ?", array_merge($params, [$pg['per'], $pg['offset']]));
$covers = edition_covers(array_column($rows, 'id'));
$people = book_contributors(array_column($rows, 'book_id'));
$categories = all_categories();
$languages = all_languages();

$title = 'Book master';
$subtitle = number_format($total) . ' edition' . ($total === 1 ? '' : 's') . ($f['archived'] ? ' archived' : ' shared by all stores');
$active = 'master';
$actions = '<a class="btn btn-primary" href="' . e(url($base . 'book_form.php')) . '">' . icon('plus') . ' Add a new book</a>';
require APP_ROOT . '/app/views/panel_top.php';
?>
<?php if (!$isAdmin): ?>
  <div class="alert alert-info">Search the shared master first. If the book and edition are already here, tap <b>Sell this</b> and set your discount. Only add a new book if it’s missing — you’ll be able to edit what your store adds.</div>
<?php endif; ?>
<form class="toolbar" method="get" role="search">
  <?php if ($f['archived']): ?><input type="hidden" name="archived" value="1"><?php endif; ?>
  <div class="search"><?= icon('search') ?><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Title, author, publisher or ISBN" aria-label="Search the book master" autofocus></div>
  <div class="filters">
    <select name="category" aria-label="Category" data-autosubmit>
      <option value="">All categories</option>
      <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $f['category'] === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
    </select>
    <select name="language" aria-label="Language" data-autosubmit>
      <option value="">Any language</option>
      <?php foreach ($languages as $l): ?><option value="<?= e($l['code']) ?>" <?= $f['language'] === $l['code'] ? 'selected' : '' ?>><?= e($l['name']) ?></option><?php endforeach; ?>
    </select>
    <select name="owner" aria-label="Added by" data-autosubmit>
      <option value="">Added by anyone</option>
      <?php if (!$isAdmin): ?><option value="mine" <?= $f['owner'] === 'mine' ? 'selected' : '' ?>>Added by my store</option><?php endif; ?>
      <option value="admin" <?= $f['owner'] === 'admin' ? 'selected' : '' ?>>Added by system admin</option>
      <option value="stores" <?= $f['owner'] === 'stores' ? 'selected' : '' ?>>Added by stores</option>
    </select>
    <?php if (!$isAdmin): ?>
      <select name="shelf" aria-label="On my shelf" data-autosubmit>
        <option value="">On my shelf or not</option>
        <option value="off" <?= $f['shelf'] === 'off' ? 'selected' : '' ?>>Not on my shelf yet</option>
        <option value="on" <?= $f['shelf'] === 'on' ? 'selected' : '' ?>>Already on my shelf</option>
      </select>
    <?php endif; ?>
    <select name="sort" aria-label="Sort" data-autosubmit>
      <?php foreach (['new' => 'Recently added', 'title' => 'Title A–Z', 'mrp' => 'MRP low → high', 'year' => 'Newest editions'] as $k => $l): ?>
        <option value="<?= $k ?>" <?= $f['sort'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-ghost" type="submit"><?= icon('filter') ?> Apply</button>
  </div>
</form>
<?php if ($isAdmin): ?>
  <nav class="chips">
    <a class="chip<?= !$f['archived'] ? ' is-active' : '' ?>" href="<?= e(current_url_with(['archived' => null, 'page' => null])) ?>">In use</a>
    <a class="chip<?= $f['archived'] ? ' is-active' : '' ?>" href="<?= e(current_url_with(['archived' => 1, 'page' => null])) ?>">Archived</a>
  </nav>
<?php endif; ?>

<section class="card">
<?php if (!$rows): ?>
  <div class="empty"><?= icon('book') ?><h3><?= $f['q'] !== '' ? 'Not in the master yet' : 'No books found' ?></h3>
    <p><?= $f['q'] !== '' ? 'Nobody has added “' . e($f['q']) . '” yet. Add it once and every store can sell it.' : 'Try clearing the filters.' ?></p>
    <a class="btn btn-primary" href="<?= e(url($base . 'book_form.php', ['title' => $f['q'] !== '' && !preg_match('/^\d[\d-]+$/', $f['q']) ? $f['q'] : null, 'isbn' => preg_match('/^\d[\d-]+X?$/i', $f['q']) ? $f['q'] : null])) ?>"><?= icon('plus') ?> Add a new book</a></div>
<?php else: ?>
  <ul class="list">
  <?php foreach ($rows as $r):
      $owner = $r['created_by_store_id'] !== null ? (int) $r['created_by_store_id'] : null;
      $canEdit = can_edit_record($owner) || can_edit_record($r['book_owner_store_id'] !== null ? (int) $r['book_owner_store_id'] : null);
  ?>
    <li class="list-item">
      <img class="thumb" src="<?= e($covers[(int) $r['id']] ?? placeholder_cover()) ?>" data-fallback="<?= e(placeholder_cover()) ?>" alt="" loading="lazy" referrerpolicy="no-referrer">
      <div class="list-main">
        <a class="list-title" href="<?= e(url($base . 'book_form.php', ['edition' => $r['id']])) ?>"><?= e($r['title']) ?><?= $r['subtitle'] ? ': <span class="muted">' . e($r['subtitle']) . '</span>' : '' ?></a>
        <div class="list-meta">
          <?php if ($by = byline($people[(int) $r['book_id']] ?? [])): ?><span>by <?= e($by) ?></span><?php endif; ?>
          <?php if ($ln = edition_line($r)): ?><span><?= e($ln) ?></span><?php endif; ?>
          <?php if ($r['isbn13']): ?><span class="mono">ISBN <?= e(isbn_display($r['isbn13'])) ?></span><?php endif; ?>
        </div>
        <div class="list-meta">
          <span class="badge badge-plain badge-<?= $owner === null ? 'violet' : ($owner === $myStore ? 'green' : 'grey') ?>">Added by <?= e(owner_label($owner, $r['owner_store_name'])) ?></span>
          <span><?= (int) $r['sellers'] ?> store<?= (int) $r['sellers'] === 1 ? '' : 's' ?> selling</span>
          <?php if ((int) $r['edition_count'] > 1): ?><span><?= (int) $r['edition_count'] ?> editions</span><?php endif; ?>
        </div>
        <?php if ($r['description']): ?><p class="list-desc"><?= e(excerpt($r['description'], 200)) ?></p><?php endif; ?>
        <div class="list-actions">
          <?php if ($myStore): ?>
            <?php if ($r['my_listing']): ?>
              <a class="btn btn-ghost btn-sm" href="<?= e(url('store-admin/listing_form.php', ['edition' => $r['id']])) ?>"><?= icon('check') ?> On your shelf · <?= e(money(max(0, $r['mrp'] - $r['my_discount']))) ?> · <?= (int) $r['my_stock'] ?> in stock</a>
            <?php else: ?>
              <a class="btn btn-accent btn-sm" href="<?= e(url('store-admin/listing_form.php', ['edition' => $r['id']])) ?>"><?= icon('cart') ?> Sell this</a>
            <?php endif; ?>
          <?php endif; ?>
          <a class="btn btn-ghost btn-sm" href="<?= e(url($base . 'book_form.php', ['edition' => $r['id']])) ?>"><?= icon($canEdit ? 'edit' : 'eye') ?> <?= $canEdit ? 'Edit' : 'Details' ?></a>
          <a class="btn btn-ghost btn-sm" href="<?= e(url($base . 'book_form.php', ['book' => $r['book_id']])) ?>"><?= icon('plus') ?> Other edition</a>
          <?php if ($isAdmin && !$f['archived']): ?>
            <form method="post" data-confirm="Delete &quot;<?= e($r['title']) ?>&quot; (this edition) from the master for ALL stores? If it was ever sold it will be archived instead.">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="edition_id" value="<?= (int) $r['id'] ?>">
              <input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>">
              <button class="btn btn-danger btn-sm" type="submit"><?= icon('trash') ?> Delete</button>
            </form>
          <?php elseif ($isAdmin): ?>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="restore"><input type="hidden" name="edition_id" value="<?= (int) $r['id'] ?>">
              <button class="btn btn-ghost btn-sm" type="submit">Restore</button></form>
          <?php endif; ?>
        </div>
      </div>
      <div class="list-side">
        <span class="list-price"><?= e(money($r['mrp'])) ?></span>
        <span class="small muted">MRP</span>
      </div>
    </li>
  <?php endforeach; ?>
  </ul>
<?php endif; ?>
</section>
<?= pagination_links($pg) ?>
<?php require APP_ROOT . '/app/views/panel_bottom.php';
