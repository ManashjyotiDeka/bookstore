<?php
require __DIR__ . '/../app/bootstrap.php';
boot('admin');
$user = require_admin();

$f = [
    'actor_type' => in_enum($_GET, 'actor_type', ['', 'admin', 'store_admin', 'customer', 'guest', 'system'], ''),
    'actor_id'   => in_int($_GET, 'actor_id'),
    'store'      => in_int($_GET, 'store'),
    'action'     => in_str($_GET, 'action', 60),
    'q'          => in_str($_GET, 'q', 100),
    'from'       => in_date($_GET, 'from'),
    'to'         => in_date($_GET, 'to'),
];
$where = ['1=1'];
$params = [];
if ($f['actor_type']) { $where[] = 'actor_type = ?'; $params[] = $f['actor_type']; }
if ($f['actor_id']) { $where[] = 'actor_id = ?'; $params[] = $f['actor_id']; }
if ($f['store']) { $where[] = 'store_id = ?'; $params[] = $f['store']; }
if ($f['action'] !== '') { $where[] = 'action LIKE ?'; $params[] = addcslashes($f['action'], '%_\\') . '%'; }
if ($f['q'] !== '') { $where[] = '(description LIKE ? OR actor_name LIKE ? OR ip = ?)'; array_push($params, like($f['q']), like($f['q']), $f['q']); }
if ($f['from']) { $where[] = 'created_at >= ?'; $params[] = $f['from'] . ' 00:00:00'; }
if ($f['to']) { $where[] = 'created_at <= ?'; $params[] = $f['to'] . ' 23:59:59'; }
$w = implode(' AND ', $where);

$total = (int) q_val("SELECT COUNT(*) FROM activity_logs WHERE $w", $params);
$pg = paginate($total, 30);
$rows = q_all("SELECT * FROM activity_logs WHERE $w ORDER BY id DESC LIMIT ? OFFSET ?", array_merge($params, [$pg['per'], $pg['offset']]));
$actions = array_column(q_all('SELECT DISTINCT action FROM activity_logs ORDER BY action LIMIT 200'), 'action');
$groups = array_values(array_unique(array_map(fn($a) => explode('.', $a)[0], $actions)));
$storeNames = store_name_map();

$panel = 'admin';
$title = 'Activity log';
$subtitle = 'Everything admins, store admins and customers changed — ' . number_format($total) . ' event' . ($total === 1 ? '' : 's');
$active = 'activity';
$actions = '';
require APP_ROOT . '/app/views/panel_top.php';
?>
<form class="toolbar" method="get" role="search">
  <?php if ($f['actor_id']): ?><input type="hidden" name="actor_id" value="<?= (int) $f['actor_id'] ?>"><?php endif; ?>
  <div class="search"><?= icon('search') ?><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Search description, person or IP" aria-label="Search activity"></div>
  <div class="filters">
    <select name="actor_type" aria-label="Who" data-autosubmit>
      <option value="">Everyone</option>
      <?php foreach (['admin', 'store_admin', 'customer', 'guest'] as $t): ?><option value="<?= $t ?>" <?= $f['actor_type'] === $t ? 'selected' : '' ?>><?= e(actor_label($t)) ?>s</option><?php endforeach; ?>
    </select>
    <select name="store" aria-label="Store" data-autosubmit>
      <option value="">All stores</option>
      <?php foreach ($storeNames as $id => $n): ?><option value="<?= $id ?>" <?= $f['store'] === $id ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
    </select>
    <select name="action" aria-label="Type" data-autosubmit>
      <option value="">Any type</option>
      <?php foreach ($groups as $g): ?><option value="<?= e($g) ?>" <?= $f['action'] === $g ? 'selected' : '' ?>><?= e(ucfirst(str_replace('_', ' ', $g))) ?></option><?php endforeach; ?>
    </select>
    <input type="date" name="from" value="<?= e($f['from']) ?>" aria-label="From">
    <input type="date" name="to" value="<?= e($f['to']) ?>" aria-label="To">
    <button class="btn btn-ghost" type="submit"><?= icon('filter') ?> Apply</button>
  </div>
</form>
<?php if ($f['actor_id']): ?><p class="small">Showing one <?= e(strtolower(actor_label($f['actor_type'] ?: 'guest'))) ?> (#<?= (int) $f['actor_id'] ?>) · <a href="<?= e(current_url_with(['actor_id' => null, 'page' => null])) ?>">show everyone</a></p><?php endif; ?>
<section class="card"><?php render_activity_table($rows, $storeNames); ?></section>
<?= pagination_links($pg) ?>
<?php require APP_ROOT . '/app/views/panel_bottom.php';
