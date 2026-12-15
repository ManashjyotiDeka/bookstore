<?php
require __DIR__ . '/../app/bootstrap.php';
boot('admin');
$user = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $s = q_one('SELECT * FROM stores WHERE id = ?', [in_int($_POST, 'store_id')]);
    $act = in_enum($_POST, 'action', ['toggle', 'delete'], '');
    if (!$s) {
        flash('error', 'Store not found.');
    } elseif ($act === 'toggle') {
        $new = $s['status'] === 'active' ? 'inactive' : 'active';
        q('UPDATE stores SET status = ? WHERE id = ?', [$new, (int) $s['id']]);
        log_activity('store.' . ($new === 'active' ? 'activate' : 'deactivate'), ucfirst($new === 'active' ? 'activated' : 'deactivated') . ' store "' . $s['name'] . '"', 'store', (int) $s['id'], [], (int) $s['id']);
        flash('success', '"' . $s['name'] . '" is now ' . ($new === 'active' ? 'live in the shop.' : 'hidden. Its admins can no longer sign in.'));
    } elseif ($act === 'delete') {
        $used = (int) q_val('SELECT COUNT(*) FROM orders WHERE store_id = ?', [(int) $s['id']]);
        if ($used) {
            flash('error', 'This store has orders, so it can’t be deleted. Deactivate it instead.');
        } else {
            q('DELETE FROM store_admins WHERE store_id = ?', [(int) $s['id']]);
            q('DELETE FROM stores WHERE id = ?', [(int) $s['id']]);
            log_activity('store.delete', 'Deleted store "' . $s['name'] . '"', 'store', (int) $s['id'], [], (int) $s['id']);
            flash('success', 'Store deleted.');
        }
    }
    redirect(safe_next(in_str($_POST, 'back', 500), 'admin/stores.php'));
}

$q = in_str($_GET, 'q', 100);
$where = '1=1';
$params = [];
if ($q !== '') { $where = '(s.name LIKE ? OR s.phone LIKE ? OR s.address LIKE ?)'; $params = [like($q), like($q), like($q)]; }
$total = (int) q_val("SELECT COUNT(*) FROM stores s WHERE $where", $params);
$pg = paginate($total, 20);
$rows = q_all("SELECT s.*,
        (SELECT COUNT(*) FROM store_listings l WHERE l.store_id = s.id) AS products,
        (SELECT COUNT(*) FROM book_editions e WHERE e.created_by_store_id = s.id) AS contributed,
        (SELECT COUNT(*) FROM orders o WHERE o.store_id = s.id) AS orders,
        (SELECT COUNT(*) FROM orders o WHERE o.store_id = s.id AND o.status = 'pending') AS pending,
        (SELECT COUNT(*) FROM store_admins a WHERE a.store_id = s.id) AS admins
      FROM stores s WHERE $where ORDER BY s.status = 'active' DESC, s.name LIMIT ? OFFSET ?", array_merge($params, [$pg['per'], $pg['offset']]));


$panel = 'admin';
$title = 'Stores';
$subtitle = number_format($total) . ' bookshop' . ($total === 1 ? '' : 's');
$active = 'stores';
$actions = '<a class="btn btn-primary" href="' . e(url('admin/store_form.php')) . '">' . icon('plus') . ' New store</a>';
require APP_ROOT . '/app/views/panel_top.php';
?>
<form class="toolbar" method="get" role="search">
  <div class="search"><?= icon('search') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search by name, phone or address" aria-label="Search stores"></div>
</form>
<section class="card">
<?php if (!$rows): ?>
  <div class="empty"><?= icon('store') ?><h3>No stores yet</h3><a class="btn btn-primary" href="<?= e(url('admin/store_form.php')) ?>"><?= icon('plus') ?> Create a store</a></div>
<?php else: ?>
  <ul class="list">
  <?php foreach ($rows as $s): ?>
    <li class="list-item">
      <span class="store-initial" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($s['name'], 0, 1))) ?></span>
      <div class="list-main">
        <a class="list-title" href="<?= e(url('admin/store_form.php', ['id' => $s['id']])) ?>"><?= e($s['name']) ?></a>
        <div class="list-meta">
          <?php if ($s['phone']): ?><span><?= e($s['phone']) ?></span><?php endif; ?>
          <span><?= (int) $s['products'] ?> books on shelf</span><span><?= (int) $s['contributed'] ?> added to master</span>
          <span><?= (int) $s['orders'] ?> orders<?= (int) $s['pending'] ? ' (' . (int) $s['pending'] . ' pending)' : '' ?></span>
          <span><?= (int) $s['admins'] ?> admin<?= (int) $s['admins'] === 1 ? '' : 's' ?></span>
        </div>
        <?php if ($s['description']): ?><p class="list-desc"><?= e(excerpt($s['description'], 160)) ?></p><?php endif; ?>
        <div class="list-actions">
          <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/store_form.php', ['id' => $s['id']])) ?>"><?= icon('edit') ?> Edit</a>
          <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/store_admins.php', ['store_id' => $s['id']])) ?>"><?= icon('users') ?> Admins</a>
          <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/shelves.php', ['store' => $s['id']])) ?>"><?= icon('box') ?> Shelf</a>
          <form method="post" data-confirm="<?= $s['status'] === 'active' ? 'Hide this store from the shop and block its admins?' : 'Make this store live again?' ?>">
            <?= csrf_field() ?><input type="hidden" name="store_id" value="<?= (int) $s['id'] ?>"><input type="hidden" name="action" value="toggle">
            <input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>">
            <button class="btn btn-ghost btn-sm" type="submit"><?= $s['status'] === 'active' ? 'Deactivate' : 'Activate' ?></button>
          </form>
          <?php if (!(int) $s['orders']): ?>
          <form method="post" data-confirm="Delete this store, its shelf and its admin logins permanently? Books it added stay in the master (owned by the system admin).">
            <?= csrf_field() ?><input type="hidden" name="store_id" value="<?= (int) $s['id'] ?>"><input type="hidden" name="action" value="delete">
            <button class="btn btn-danger btn-sm" type="submit"><?= icon('trash') ?> Delete</button>
          </form>
          <?php endif; ?>
        </div>
      </div>
      <div class="list-side">
        <span class="badge badge-<?= $s['status'] === 'active' ? 'green' : 'grey' ?>"><?= $s['status'] === 'active' ? 'Live' : 'Inactive' ?></span>
        <a class="small" href="<?= e(url('public/store.php', ['storeid' => $s['id']])) ?>" target="_blank" rel="noopener">Shop ↗</a>
      </div>
    </li>
  <?php endforeach; ?>
  </ul>
<?php endif; ?>
</section>
<?= pagination_links($pg) ?>
<?php require APP_ROOT . '/app/views/panel_bottom.php';
