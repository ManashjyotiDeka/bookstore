<?php
require __DIR__ . '/../app/bootstrap.php';
boot('admin');
$user = require_admin();

$store = null;
if ($id = in_int($_GET, 'id')) {
    $store = q_one('SELECT * FROM stores WHERE id = ?', [$id]);
    if (!$store) { flash('error', 'Store not found.'); redirect('admin/stores.php'); }
}
$v = $store ?? ['name' => '', 'description' => '', 'address' => '', 'phone' => '', 'email' => '', 'status' => 'active'];
$v['admin_username'] = '';
$v['admin_name'] = '';
$errors = [];
$suggestPw = generate_password();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v = [
        'name'        => in_str($_POST, 'name', 150),
        'description' => in_str($_POST, 'description', 5000),
        'address'     => in_str($_POST, 'address', 255),
        'phone'       => in_str($_POST, 'phone', 30),
        'email'       => in_str($_POST, 'email', 100),
        'status'      => in_enum($_POST, 'status', ['active', 'inactive'], 'active'),
        'admin_username' => in_str($_POST, 'admin_username', 50),
        'admin_name'  => in_str($_POST, 'admin_name', 100),
    ];
    $pw = is_string($_POST['admin_password'] ?? null) ? $_POST['admin_password'] : '';

    if ($v['name'] === '') $errors['name'] = 'Enter the store name.';
    if ($v['phone'] !== '' && !preg_match('/^[0-9+\-\s()]{6,30}$/', $v['phone'])) $errors['phone'] = 'Enter a valid phone number.';
    if ($v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
    if (!$store) {
        if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $v['admin_username'])) $errors['admin_username'] = '3–50 letters, numbers, dot, dash or underscore.';
        elseif (q_val('SELECT 1 FROM store_admins WHERE username = ?', [$v['admin_username']])) $errors['admin_username'] = 'That username is taken.';
        if ($p = password_problem($pw, $v['admin_username'])) $errors['admin_password'] = $p;
    }

    if (!$errors) {
        if ($store) {
            q('UPDATE stores SET name=?, description=?, address=?, phone=?, email=?, status=? WHERE id=?',
              [$v['name'], $v['description'] ?: null, $v['address'] ?: null, $v['phone'] ?: null, $v['email'] ?: null, $v['status'], (int) $store['id']]);
            log_activity('store.update', 'Updated store "' . $v['name'] . '"', 'store', (int) $store['id'], [], (int) $store['id']);
            flash('success', 'Store details saved.');
            redirect('admin/stores.php');
        }
        db()->beginTransaction();
        try {
            q('INSERT INTO stores (name, description, address, phone, email, status) VALUES (?,?,?,?,?,?)',
              [$v['name'], $v['description'] ?: null, $v['address'] ?: null, $v['phone'] ?: null, $v['email'] ?: null, $v['status']]);
            $sid = (int) db()->lastInsertId();
            q('INSERT INTO store_admins (store_id, username, password, full_name) VALUES (?,?,?,?)',
              [$sid, $v['admin_username'], password_hash($pw, PASSWORD_DEFAULT), $v['admin_name'] ?: $v['name'] . ' Admin']);
            db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            throw $e;
        }
        log_activity('store.create', 'Created store "' . $v['name'] . '" with admin ' . $v['admin_username'], 'store', $sid, [], $sid);
        $_SESSION['__new_creds'] = ['username' => $v['admin_username'], 'password' => $pw, 'store' => $v['name']];
        flash('success', 'Store created. Share the sign-in details below with the store owner.');
        redirect(url('admin/store_admins.php', ['store_id' => $sid]));
    }
    flash('error', 'Please fix the highlighted fields.');
}
$err = fn(string $k) => isset($errors[$k]) ? '<p class="field-error">' . e($errors[$k]) . '</p>' : '';

$panel = 'admin';
$title = $store ? 'Edit store' : 'New store';
$subtitle = $store ? $store['name'] : 'Create a bookshop and its first admin login.';
$active = 'stores';
$back = [url('admin/stores.php'), 'Stores'];
require APP_ROOT . '/app/views/panel_top.php';
?>
<form method="post" class="product-form" novalidate>
  <?= csrf_field() ?>
  <section class="card form-card">
    <h2 class="card-title"><?= icon('store') ?> Store details</h2>
    <div class="field<?= isset($errors['name']) ? ' has-error' : '' ?>"><label for="n">Store name <span class="req">*</span></label>
      <input id="n" name="name" type="text" maxlength="150" required value="<?= e($v['name']) ?>"><?= $err('name') ?></div>
    <div class="field"><label for="d">About the store</label>
      <textarea id="d" name="description" rows="3" maxlength="5000"><?= e($v['description']) ?></textarea>
      <p class="hint">Shown at the top of the store’s shop page.</p></div>
    <div class="field"><label for="a">Address</label><input id="a" name="address" type="text" maxlength="255" value="<?= e($v['address']) ?>"></div>
    <div class="grid-2">
      <div class="field<?= isset($errors['phone']) ? ' has-error' : '' ?>"><label for="ph">Phone</label><input id="ph" name="phone" type="tel" maxlength="30" value="<?= e($v['phone']) ?>"><?= $err('phone') ?></div>
      <div class="field<?= isset($errors['email']) ? ' has-error' : '' ?>"><label for="em">Email</label><input id="em" name="email" type="email" maxlength="100" value="<?= e($v['email']) ?>"><?= $err('email') ?></div>
    </div>
    <fieldset class="field"><legend>Status</legend>
      <div class="segmented">
        <label><input type="radio" name="status" value="active" <?= $v['status'] === 'active' ? 'checked' : '' ?>><span>Live</span></label>
        <label><input type="radio" name="status" value="inactive" <?= $v['status'] !== 'active' ? 'checked' : '' ?>><span>Inactive</span></label>
      </div></fieldset>
  </section>

  <?php if (!$store): ?>
  <section class="card form-card">
    <h2 class="card-title"><?= icon('key') ?> First store admin</h2>
    <div class="grid-2">
      <div class="field<?= isset($errors['admin_username']) ? ' has-error' : '' ?>"><label for="au">Username <span class="req">*</span></label>
        <input id="au" name="admin_username" type="text" maxlength="50" autocapitalize="none" spellcheck="false" autocomplete="off" value="<?= e($v['admin_username']) ?>"><?= $err('admin_username') ?></div>
      <div class="field"><label for="an">Full name</label><input id="an" name="admin_name" type="text" maxlength="100" value="<?= e($v['admin_name']) ?>"></div>
    </div>
    <div class="field<?= isset($errors['admin_password']) ? ' has-error' : '' ?>"><label for="ap">Password <span class="req">*</span></label>
      <input id="ap" name="admin_password" type="text" maxlength="128" autocomplete="new-password" spellcheck="false" value="<?= e($suggestPw) ?>">
      <p class="hint">A strong password is suggested. It is shown once after saving — then only its secure hash is stored.</p><?= $err('admin_password') ?></div>
  </section>
  <?php else: ?>
  <p class="muted small">Manage this store’s logins under <a href="<?= e(url('admin/store_admins.php', ['store_id' => $store['id']])) ?>">Store admins</a>.</p>
  <?php endif; ?>

  <div class="save-bar"><div class="save-bar-actions">
    <a class="btn btn-ghost" href="<?= e(url('admin/stores.php')) ?>">Cancel</a>
    <button class="btn btn-primary" type="submit"><?= icon('check') ?> <?= $store ? 'Save store' : 'Create store' ?></button>
  </div></div>
</form>
<?php require APP_ROOT . '/app/views/panel_bottom.php';
