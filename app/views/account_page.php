<?php
/** Change-own-password page for both panels. Expects $panel, $user */
defined('APP_ROOT') || exit;
$role = $panel;
$table = ROLE_TABLES[$role];
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $s = fn($k) => is_string($_POST[$k] ?? null) ? substr($_POST[$k], 0, 128) : '';
    $error = change_own_password($role, (int) $user['id'], $s('current'), $s('new'), $s('confirm'));
    if (!$error) {
        log_activity('account.password', 'Changed own password');
        flash('success', 'Password changed.');
        redirect(($panel === 'admin' ? 'admin/' : 'store-admin/') . 'account.php');
    }
}
$me = q_one("SELECT * FROM `$table` WHERE id = ?", [(int) $user['id']]);
$recent = q_all('SELECT * FROM access_logs WHERE actor_type = ? AND (actor_id = ? OR identifier = ?) ORDER BY id DESC LIMIT 10',
    [$role, (int) $user['id'], $me['username']]);

$title = 'My account';
$subtitle = $me['full_name'] ?: $me['username'];
$active = 'account';
require APP_ROOT . '/app/views/panel_top.php';
?>
<div class="dash-grid">
  <form method="post" class="card form-card" novalidate>
    <?= csrf_field() ?>
    <h2 class="card-title"><?= icon('key') ?> Change password</h2>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <input type="text" name="username" value="<?= e($me['username']) ?>" autocomplete="username" hidden>
    <div class="field"><label for="c">Current password</label><input id="c" name="current" type="password" autocomplete="current-password" required></div>
    <div class="field"><label for="n">New password</label><input id="n" name="new" type="password" autocomplete="new-password" minlength="8" required>
      <p class="hint">At least 8 characters with letters and numbers.</p></div>
    <div class="field"><label for="r">Repeat new password</label><input id="r" name="confirm" type="password" autocomplete="new-password" required></div>
    <button class="btn btn-primary" type="submit"><?= icon('check') ?> Update password</button>
  </form>
  <section class="card">
    <div class="card-head"><h2>Your recent sign-ins</h2></div>
    <dl class="kv card-pad"><dt>Username</dt><dd class="mono"><?= e($me['username']) ?></dd>
      <dt>Last sign-in</dt><dd><?= e($me['last_login_at'] ? fmt_datetime($me['last_login_at']) . ' · ' . $me['last_login_ip'] : '—') ?></dd></dl>
    <ul class="list">
      <?php foreach ($recent as $r): ?>
        <li class="list-item"><div class="list-main"><span class="small"><b><?= e(access_event_label($r['event'])) ?></b> · <?= e(ua_summary($r['user_agent'])) ?></span>
          <div class="list-meta"><span class="mono"><?= e($r['ip']) ?></span><span><?= e(fmt_datetime($r['created_at'])) ?></span></div></div>
          <div class="list-side"><span class="badge badge-plain badge-<?= (int) $r['success'] ? 'green' : 'red' ?>"><?= (int) $r['success'] ? 'OK' : 'Failed' ?></span></div></li>
      <?php endforeach; ?>
    </ul>
    <p class="card-pad hint">Don’t recognise a sign-in? Change your password now.</p>
  </section>
</div>
<?php require APP_ROOT . '/app/views/panel_bottom.php';
