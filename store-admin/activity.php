<?php
require __DIR__ . '/../app/bootstrap.php';
boot('store_admin');
$user = require_store_admin();
$sid = (int) $user['store_id'];

// Only this store's events, and never other stores' or system-wide security data.
$who = in_enum($_GET, 'who', ['', 'store_admin', 'customer'], '');
$where = 'store_id = ?';
$params = [$sid];
if ($who) { $where .= ' AND actor_type = ?'; $params[] = $who; }
$total = (int) q_val("SELECT COUNT(*) FROM activity_logs WHERE $where", $params);
$pg = paginate($total, 30);
$rows = q_all("SELECT * FROM activity_logs WHERE actor_type != 'admin' AND $where ORDER BY id DESC LIMIT ? OFFSET ?", array_merge($params, [$pg['per'], $pg['offset']]));

$panel = 'store_admin';
$title = 'Activity';
$subtitle = 'Changes made in your store and orders placed by customers';
$active = 'activity';
require APP_ROOT . '/app/views/panel_top.php';
?>
<nav class="chips">
  <?php foreach (['' => 'Everything', 'store_admin' => 'By store admins', 'customer' => 'By customers'] as $k => $l): ?>
    <a class="chip<?= $who === $k ? ' is-active' : '' ?>" href="<?= e(current_url_with(['who' => $k ?: null, 'page' => null])) ?>"><?= e($l) ?></a>
  <?php endforeach; ?>
</nav>
<section class="card"><?php render_activity_table($rows, [], false); ?></section>
<?= pagination_links($pg) ?>
<?php require APP_ROOT . '/app/views/panel_bottom.php';
