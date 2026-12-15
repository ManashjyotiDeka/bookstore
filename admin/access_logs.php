<?php
require __DIR__ . '/../app/bootstrap.php';
boot('admin');
$user = require_admin();

$f = [
    'actor_type' => in_enum($_GET, 'actor_type', ['', 'admin', 'store_admin', 'customer', 'guest'], ''),
    'event'      => in_str($_GET, 'event', 40),
    'result'     => in_enum($_GET, 'result', ['', 'ok', 'failed'], ''),
    'ip'         => in_str($_GET, 'ip', 45),
    'q'          => in_str($_GET, 'q', 100),
    'from'       => in_date($_GET, 'from'),
    'to'         => in_date($_GET, 'to'),
];
$where = ['1=1'];
$params = [];
if ($f['actor_type']) { $where[] = 'actor_type = ?'; $params[] = $f['actor_type']; }
if ($f['event'] !== '') { $where[] = 'event = ?'; $params[] = $f['event']; }
if ($f['result'] === 'ok') { $where[] = 'success = 1'; }
if ($f['result'] === 'failed') { $where[] = "success = 0 AND event NOT IN ('logout','session_expired','otp_sent')"; }
if ($f['ip'] !== '') { $where[] = 'ip = ?'; $params[] = $f['ip']; }
if ($f['q'] !== '') { $where[] = '(identifier LIKE ? OR details LIKE ?)'; array_push($params, like($f['q']), like($f['q'])); }
if ($f['from']) { $where[] = 'created_at >= ?'; $params[] = $f['from'] . ' 00:00:00'; }
if ($f['to']) { $where[] = 'created_at <= ?'; $params[] = $f['to'] . ' 23:59:59'; }
$w = implode(' AND ', $where);

$total = (int) q_val("SELECT COUNT(*) FROM access_logs WHERE $w", $params);
$pg = paginate($total, 30);
$rows = q_all("SELECT * FROM access_logs WHERE $w ORDER BY id DESC LIMIT ? OFFSET ?", array_merge($params, [$pg['per'], $pg['offset']]));
$events = array_column(q_all('SELECT DISTINCT event FROM access_logs ORDER BY event'), 'event');
$suspicious = q_all("SELECT ip, COUNT(*) c, MAX(created_at) last FROM access_logs
                      WHERE success = 0 AND event IN ('login_failed','login_locked','otp_failed','csrf_failed','csrf_blocked')
                        AND created_at >= NOW() - INTERVAL 1 DAY GROUP BY ip HAVING c >= 3 ORDER BY c DESC LIMIT 5");

$panel = 'admin';
$title = 'Access logs';
$subtitle = 'Sign-ins, sign-outs, failed attempts, lockouts and OTP checks';
$active = 'access';
require APP_ROOT . '/app/views/panel_top.php';
?>
<?php if ($suspicious): ?>
  <div class="alert alert-warning"><b>Repeated failures in the last 24 h:</b>
    <ul><?php foreach ($suspicious as $s): ?><li><a class="mono" href="<?= e(url('admin/access_logs.php', ['ip' => $s['ip']])) ?>"><?= e($s['ip']) ?></a> — <?= (int) $s['c'] ?> failures, last <?= e(time_ago($s['last'])) ?></li><?php endforeach; ?></ul>
  </div>
<?php endif; ?>
<form class="toolbar" method="get" role="search">
  <div class="search"><?= icon('search') ?><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Username, phone or details" aria-label="Search"></div>
  <div class="filters">
    <select name="actor_type" aria-label="Account type" data-autosubmit>
      <option value="">All accounts</option>
      <?php foreach (['admin', 'store_admin', 'customer', 'guest'] as $t): ?><option value="<?= $t ?>" <?= $f['actor_type'] === $t ? 'selected' : '' ?>><?= e(actor_label($t)) ?></option><?php endforeach; ?>
    </select>
    <select name="event" aria-label="Event" data-autosubmit>
      <option value="">All events</option>
      <?php foreach ($events as $ev): ?><option value="<?= e($ev) ?>" <?= $f['event'] === $ev ? 'selected' : '' ?>><?= e(access_event_label($ev)) ?></option><?php endforeach; ?>
    </select>
    <select name="result" aria-label="Result" data-autosubmit>
      <option value="">Any result</option><option value="ok" <?= $f['result'] === 'ok' ? 'selected' : '' ?>>Successful</option><option value="failed" <?= $f['result'] === 'failed' ? 'selected' : '' ?>>Failed</option>
    </select>
    <input type="text" name="ip" value="<?= e($f['ip']) ?>" placeholder="IP address" aria-label="IP address">
    <input type="date" name="from" value="<?= e($f['from']) ?>" aria-label="From">
    <input type="date" name="to" value="<?= e($f['to']) ?>" aria-label="To">
    <button class="btn btn-ghost" type="submit"><?= icon('filter') ?> Apply</button>
  </div>
</form>
<p class="small muted"><?= number_format($total) ?> event<?= $total === 1 ? '' : 's' ?></p>
<section class="card"><?php render_access_table($rows); ?></section>
<?= pagination_links($pg) ?>
<?php require APP_ROOT . '/app/views/panel_bottom.php';
