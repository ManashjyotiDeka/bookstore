<?php
require __DIR__ . '/../app/bootstrap.php';
boot('admin');
$user = require_admin();

$f = [
    'area'       => in_enum($_GET, 'area', ['', 'public', 'admin', 'store_admin'], ''),
    'actor_type' => in_enum($_GET, 'actor_type', ['', 'admin', 'store_admin', 'customer', 'guest'], ''),
    'actor_id'   => in_int($_GET, 'actor_id'),
    'path'       => in_str($_GET, 'path', 200),
    'ip'         => in_str($_GET, 'ip', 45),
    'visitor'    => preg_replace('/[^a-f0-9]/', '', in_str($_GET, 'visitor', 16)),
    'status'     => in_enum($_GET, 'status', ['', 'errors'], ''),
    'from'       => in_date($_GET, 'from'),
    'to'         => in_date($_GET, 'to'),
];
$where = ['1=1'];
$params = [];
if ($f['area']) { $where[] = 'area = ?'; $params[] = $f['area']; }
if ($f['actor_type']) { $where[] = 'actor_type = ?'; $params[] = $f['actor_type']; }
if ($f['actor_id']) { $where[] = 'actor_id = ?'; $params[] = $f['actor_id']; }
if ($f['path'] !== '') { $where[] = 'path LIKE ?'; $params[] = like($f['path']); }
if ($f['ip'] !== '') { $where[] = 'ip = ?'; $params[] = $f['ip']; }
if ($f['visitor'] !== '') { $where[] = 'visitor = ?'; $params[] = $f['visitor']; }
if ($f['status'] === 'errors') { $where[] = 'status >= 400'; }
if ($f['from']) { $where[] = 'created_at >= ?'; $params[] = $f['from'] . ' 00:00:00'; }
if ($f['to']) { $where[] = 'created_at <= ?'; $params[] = $f['to'] . ' 23:59:59'; }
$w = implode(' AND ', $where);

$total = (int) q_val("SELECT COUNT(*) FROM page_views WHERE $w", $params);
$pg = paginate($total, 40);
$rows = q_all("SELECT * FROM page_views WHERE $w ORDER BY id DESC LIMIT ? OFFSET ?", array_merge($params, [$pg['per'], $pg['offset']]));

$summary = q_one("SELECT COUNT(*) views, COUNT(DISTINCT visitor) visitors,
                         COUNT(DISTINCT CASE WHEN actor_type='customer' THEN actor_id END) customers,
                         SUM(status >= 400) errors
                    FROM page_views WHERE area = 'public' AND created_at >= CURDATE()");
$top = q_all("SELECT path, COUNT(*) c, COUNT(DISTINCT visitor) u FROM page_views
               WHERE area = 'public' AND created_at >= NOW() - INTERVAL 7 DAY GROUP BY path ORDER BY c DESC LIMIT 8");
$topProducts = q_all("SELECT CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(query, 'productid=', -1), '&', 1) AS UNSIGNED) pid, COUNT(*) c
                        FROM page_views WHERE area='public' AND path LIKE '%/public/product.php' AND query LIKE 'productid=%'
                         AND created_at >= NOW() - INTERVAL 7 DAY GROUP BY pid ORDER BY c DESC LIMIT 5");
$pnames = [];
$pedition = [];
if ($topProducts) {
    [$in, $ps] = in_list(array_column($topProducts, 'pid'));
    foreach (q_all("SELECT l.id, b.title AS name, l.edition_id FROM store_listings l JOIN book_editions e ON e.id = l.edition_id JOIN books b ON b.id = e.book_id WHERE l.id IN $in", $ps) as $p) {
        $pnames[(int) $p['id']] = $p['name'];
        $pedition[(int) $p['id']] = (int) $p['edition_id'];
    }
}

$panel = 'admin';
$title = 'Page visits';
$subtitle = 'Every page opened in the shop and both admin panels';
$active = 'visits';
require APP_ROOT . '/app/views/panel_top.php';
?>
<div class="stats">
  <div class="card stat"><span class="stat-label"><?= icon('eye') ?> Shop views today</span><span class="stat-value"><?= number_format((int) $summary['views']) ?></span></div>
  <div class="card stat"><span class="stat-label"><?= icon('users') ?> Visitors today</span><span class="stat-value"><?= number_format((int) $summary['visitors']) ?></span></div>
  <div class="card stat"><span class="stat-label"><?= icon('user') ?> Signed-in customers</span><span class="stat-value"><?= number_format((int) $summary['customers']) ?></span></div>
  <a class="card stat" href="<?= e(url('admin/page_views.php', ['status' => 'errors'])) ?>"><span class="stat-label"><?= icon('shield') ?> Errors today</span><span class="stat-value"><?= number_format((int) $summary['errors']) ?></span></a>
</div>
<div class="dash-grid mb">
  <section class="card"><div class="card-head"><h2>Top shop pages · 7 days</h2></div>
    <?php if (!$top): ?><p class="card-pad muted small">No visits yet.</p><?php else: ?>
    <ul class="list"><?php foreach ($top as $t): ?>
      <li class="list-item"><a class="list-main mono small break" href="<?= e(url('admin/page_views.php', ['path' => $t['path']])) ?>"><?= e($t['path']) ?></a>
        <div class="list-side"><b><?= number_format((int) $t['c']) ?></b><span class="small muted"><?= number_format((int) $t['u']) ?> visitors</span></div></li>
    <?php endforeach; ?></ul><?php endif; ?>
  </section>
  <section class="card"><div class="card-head"><h2>Most viewed books · 7 days</h2></div>
    <?php if (!$topProducts): ?><p class="card-pad muted small">No product views yet.</p><?php else: ?>
    <ul class="list"><?php foreach ($topProducts as $t): ?>
      <li class="list-item"><div class="list-main small"><a href="<?= e(isset($pedition[(int) $t['pid']]) ? url('admin/book_form.php', ['edition' => $pedition[(int) $t['pid']]]) : '#') ?>"><?= e($pnames[(int) $t['pid']] ?? 'Listing #' . $t['pid']) ?></a></div>
        <div class="list-side"><b><?= number_format((int) $t['c']) ?></b></div></li>
    <?php endforeach; ?></ul><?php endif; ?>
  </section>
</div>

<form class="toolbar" method="get" role="search">
  <?php foreach (['visitor', 'actor_id'] as $h): if ($f[$h]): ?><input type="hidden" name="<?= $h ?>" value="<?= e((string) $f[$h]) ?>"><?php endif; endforeach; ?>
  <div class="search"><?= icon('search') ?><input type="search" name="path" value="<?= e($f['path']) ?>" placeholder="Page path contains…" aria-label="Path"></div>
  <div class="filters">
    <select name="area" aria-label="Area" data-autosubmit>
      <option value="">All areas</option><option value="public" <?= $f['area'] === 'public' ? 'selected' : '' ?>>Shop</option>
      <option value="store_admin" <?= $f['area'] === 'store_admin' ? 'selected' : '' ?>>Store admin panel</option><option value="admin" <?= $f['area'] === 'admin' ? 'selected' : '' ?>>Super admin panel</option>
    </select>
    <select name="actor_type" aria-label="Visitor type" data-autosubmit>
      <option value="">All visitors</option>
      <?php foreach (['guest', 'customer', 'store_admin', 'admin'] as $t): ?><option value="<?= $t ?>" <?= $f['actor_type'] === $t ? 'selected' : '' ?>><?= e(actor_label($t)) ?>s</option><?php endforeach; ?>
    </select>
    <select name="status" aria-label="Status" data-autosubmit><option value="">Any status</option><option value="errors" <?= $f['status'] ? 'selected' : '' ?>>Errors only (4xx/5xx)</option></select>
    <input type="text" name="ip" value="<?= e($f['ip']) ?>" placeholder="IP address" aria-label="IP">
    <input type="date" name="from" value="<?= e($f['from']) ?>" aria-label="From">
    <input type="date" name="to" value="<?= e($f['to']) ?>" aria-label="To">
    <button class="btn btn-ghost" type="submit"><?= icon('filter') ?> Apply</button>
  </div>
</form>
<?php if ($f['visitor']): ?><p class="small">Showing a single visit <span class="mono"><?= e($f['visitor']) ?></span> · <a href="<?= e(current_url_with(['visitor' => null, 'page' => null])) ?>">show all</a></p><?php endif; ?>
<p class="small muted"><?= number_format($total) ?> page view<?= $total === 1 ? '' : 's' ?> · kept for <?= (int) config('logs.retention_days', 180) ?> days</p>
<section class="card"><?php render_pageview_table($rows); ?></section>
<?= pagination_links($pg) ?>
<?php require APP_ROOT . '/app/views/panel_bottom.php';
