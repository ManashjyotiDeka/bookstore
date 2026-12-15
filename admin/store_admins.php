<?php
require __DIR__ . '/../app/bootstrap.php';
boot('admin');
$user = require_admin();

$store = q_one('SELECT * FROM stores WHERE id = ?', [in_int($_GET, 'store_id')]);
if (!$store) { flash('error', 'Store not found.'); redirect('admin/stores.php'); }
$sid = (int) $store['id'];
$self = url('admin/store_admins.php', ['store_id' => $sid]);
$errors = [];
$form = ['username' => '', 'full_name' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = in_enum($_POST, 'action', ['add', 'reset', 'toggle', 'delete'], '');
    if ($act === 'add') {
        $form = ['username' => in_str($_POST, 'username', 50), 'full_name' => in_str($_POST, 'full_name', 100)];
        $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $form['username'])) $errors['username'] = '3–50 letters, numbers, dot, dash or underscore.';
        elseif (q_val('SELECT 1 FROM store_admins WHERE username = ?', [$form['username']])) $errors['username'] = 'That username is taken.';
        if ($p = password_problem($pw, $form['username'])) $errors['password'] = $p;
        if (!$errors) {
            q('INSERT INTO store_admins (store_id, username, password, full_name) VALUES (?,?,?,?)',
              [$sid, $form['username'], password_hash($pw, PASSWORD_DEFAULT), $form['full_name'] ?: null]);
            log_activity('store_admin.create', 'Added store admin ' . $form['username'] . ' to "' . $store['name'] . '"', 'store_admin', (int) db()->lastInsertId(), [], $sid);
            $_SESSION['__new_creds'] = ['username' => $form['username'], 'password' => $pw, 'store' => $store['name']];
            flash('success', 'Store admin added.');
            redirect($self);
        }
    } else {
        $a = q_one('SELECT * FROM store_admins WHERE id = ? AND store_id = ?', [in_int($_POST, 'admin_id'), $sid]);
        if (!$a) {
            flash('error', 'Admin not found.');
        } elseif ($act === 'reset') {
            $pw = generate_password();
            q('UPDATE store_admins SET password = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), (int) $a['id']]);
            rate_clear('login:store_admin:' . strtolower($a['username']) . ':' . client_ip());
            log_activity('store_admin.reset_password', 'Reset password for store admin ' . $a['username'], 'store_admin', (int) $a['id'], [], $sid);
            $_SESSION['__new_creds'] = ['username' => $a['username'], 'password' => $pw, 'store' => $store['name']];
            flash('success', 'New password generated for ' . $a['username'] . '.');
        } elseif ($act === 'toggle') {
            $on = (int) $a['is_active'] ? 0 : 1;
            q('UPDATE store_admins SET is_active = ? WHERE id = ?', [$on, (int) $a['id']]);
            log_activity('store_admin.' . ($on ? 'enable' : 'disable'), ($on ? 'Enabled' : 'Disabled') . ' store admin ' . $a['username'], 'store_admin', (int) $a['id'], [], $sid);
            flash('success', $a['username'] . ($on ? ' can sign in again.' : ' is disabled and signed out.'));
        } elseif ($act === 'delete') {
            q('DELETE FROM store_admins WHERE id = ?', [(int) $a['id']]);
            log_activity('store_admin.delete', 'Deleted store admin ' . $a['username'], 'store_admin', (int) $a['id'], [], $sid);
            flash('success', 'Removed ' . $a['username'] . '.');
        }
        redirect($self);
    }
}

$creds = $_SESSION['__new_creds'] ?? null;
unset($_SESSION['__new_creds']);
$admins = q_all('SELECT * FROM store_admins WHERE store_id = ? ORDER BY id', [$sid]);
$err = fn(string $k) => isset($errors[$k]) ? '<p class="field-error">' . e($errors[$k]) . '</p>' : '';

$panel = 'admin';
$title = 'Store admins';
$subtitle = $store['name'];
$active = 'stores';
$back = [url('admin/stores.php'), 'Stores'];
require APP_ROOT . '/app/views/panel_top.php';
?>
<?php if ($creds): $loginUrl = (is_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '') . url('store-admin/login.php');
  $msg = "Store admin login for {$creds['store']}\nLink: $loginUrl\nUsername: {$creds['username']}\nPassword: {$creds['password']}"; ?>
  <section class="card card-pad card-info">
    <h2 class="card-title"><?= icon('key') ?> Sign-in details — shown only once</h2>
    <dl class="kv"><dt>Login page</dt><dd class="break"><?= e($loginUrl) ?></dd><dt>Username</dt><dd class="mono"><?= e($creds['username']) ?></dd>
      <dt>Password</dt><dd class="mono"><?= e($creds['password']) ?></dd></dl>
    <p class="list-actions"><button type="button" class="btn btn-primary btn-sm" data-copy="<?= e($msg) ?>">Copy details</button></p>
    <p class="hint">Ask the store owner to change this password from <b>My account</b> after signing in.</p>
  </section>
<?php endif; ?>

<section class="card">
  <ul class="list">
  <?php foreach ($admins as $a): ?>
    <li class="list-item">
      <span class="avatar store-initial" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($a['full_name'] ?: $a['username'], 0, 1))) ?></span>
      <div class="list-main">
        <span class="list-title"><?= e($a['full_name'] ?: $a['username']) ?></span>
        <div class="list-meta"><span class="mono"><?= e($a['username']) ?></span>
          <span>Last sign-in: <?= e($a['last_login_at'] ? fmt_datetime($a['last_login_at']) . ' from ' . $a['last_login_ip'] : 'never') ?></span></div>
        <div class="list-actions">
          <form method="post" data-confirm="Generate a new password for <?= e($a['username']) ?>? The old one stops working immediately.">
            <?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="admin_id" value="<?= (int) $a['id'] ?>">
            <button class="btn btn-ghost btn-sm" type="submit"><?= icon('key') ?> Reset password</button></form>
          <form method="post">
            <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="admin_id" value="<?= (int) $a['id'] ?>">
            <button class="btn btn-ghost btn-sm" type="submit"><?= (int) $a['is_active'] ? 'Disable' : 'Enable' ?></button></form>
          <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/activity.php', ['actor_type' => 'store_admin', 'actor_id' => $a['id']])) ?>"><?= icon('activity') ?> Activity</a>
          <form method="post" data-confirm="Delete <?= e($a['username']) ?> permanently?">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="admin_id" value="<?= (int) $a['id'] ?>">
            <button class="btn btn-danger btn-sm" type="submit"><?= icon('trash') ?></button></form>
        </div>
      </div>
      <div class="list-side"><span class="badge badge-<?= (int) $a['is_active'] ? 'green' : 'grey' ?>"><?= (int) $a['is_active'] ? 'Active' : 'Disabled' ?></span></div>
    </li>
  <?php endforeach; ?>
  <?php if (!$admins): ?><li class="empty"><?= icon('users') ?><h3>No admins for this store</h3></li><?php endif; ?>
  </ul>
</section>

<form method="post" class="card form-card" novalidate>
  <?= csrf_field() ?><input type="hidden" name="action" value="add">
  <h2 class="card-title"><?= icon('plus') ?> Add another admin</h2>
  <div class="grid-2">
    <div class="field<?= isset($errors['username']) ? ' has-error' : '' ?>"><label for="u">Username</label>
      <input id="u" name="username" type="text" maxlength="50" autocapitalize="none" spellcheck="false" autocomplete="off" value="<?= e($form['username']) ?>"><?= $err('username') ?></div>
    <div class="field"><label for="fn">Full name</label><input id="fn" name="full_name" type="text" maxlength="100" value="<?= e($form['full_name']) ?>"></div>
  </div>
  <div class="field<?= isset($errors['password']) ? ' has-error' : '' ?>"><label for="pw">Password</label>
    <input id="pw" name="password" type="text" maxlength="128" autocomplete="new-password" spellcheck="false" value="<?= e(generate_password()) ?>"><?= $err('password') ?></div>
  <button class="btn btn-primary" type="submit"><?= icon('plus') ?> Add admin</button>
</form>
<?php require APP_ROOT . '/app/views/panel_bottom.php';
