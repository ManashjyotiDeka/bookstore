<?php
/**
 * Create (or reset) a SUPER ADMIN account.
 *
 *  1. In app/config.php set  'setup_key' => 'some-long-random-text'
 *  2. Open  https://your-site/install/create_admin.php?key=some-long-random-text
 *  3. Fill the form. Then set 'setup_key' => '' again (or delete this file).
 *
 * Also works from a terminal:  php install/create_admin.php <username> <password> "Full Name"
 */
require __DIR__ . '/../app/bootstrap.php';

$cli = PHP_SAPI === 'cli';
if (!$cli) {
    boot('admin', ['track' => false]);
    $key = (string) config('setup_key', '');
    $given = is_string($_REQUEST['key'] ?? null) ? $_REQUEST['key'] : '';
    if ($key === '' || strlen($key) < 12 || !hash_equals($key, $given)) {
        log_access('guest', null, null, 'setup_denied', false, 'create_admin.php without a valid key');
        abort(404);
    }
}

$msg = '';
$err = '';
if ($cli) {
    [$u, $p, $n] = [$argv[1] ?? '', $argv[2] ?? '', $argv[3] ?? ''];
} else {
    $u = in_str($_POST, 'username', 50);
    $p = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $n = in_str($_POST, 'full_name', 100);
}

if ($cli || $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $u)) $err = 'Username: 3–50 letters, numbers, dot, dash or underscore.';
    elseif ($e = password_problem($p, $u)) $err = $e;
    else {
        $exists = q_val('SELECT id FROM admins WHERE username = ?', [$u]);
        if ($exists) {
            q('UPDATE admins SET password = ?, full_name = COALESCE(NULLIF(?, ""), full_name), is_active = 1 WHERE id = ?', [password_hash($p, PASSWORD_DEFAULT), $n, $exists]);
            $msg = "Password reset for existing super admin \"$u\".";
        } else {
            q('INSERT INTO admins (username, password, full_name) VALUES (?,?,?)', [$u, password_hash($p, PASSWORD_DEFAULT), $n ?: 'Super Admin']);
            $msg = "Super admin \"$u\" created.";
        }
        log_access('admin', null, $u, 'admin_created', true, $cli ? 'via CLI' : 'via setup page');
    }
    if ($cli) {
        fwrite($err ? STDERR : STDOUT, ($err ?: $msg) . PHP_EOL);
        exit($err ? 1 : 0);
    }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex"><title>Create super admin</title><link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>"></head>
<body class="auth-page"><main class="auth-card">
<h1>Create super admin</h1>
<?php if ($msg): ?><div class="alert alert-success"><?= e($msg) ?></div>
  <div class="alert alert-warning"><b>Now remove the setup key</b> from app/config.php (set it to '') so this page is locked again.</div>
  <a class="btn btn-primary btn-block" href="<?= e(url('admin/login.php')) ?>">Go to admin sign in</a>
<?php else: ?>
  <?php if ($err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="key" value="<?= e($_REQUEST['key'] ?? '') ?>">
    <div class="field"><label for="u">Username</label><input id="u" name="username" required maxlength="50" value="<?= e($u) ?>"></div>
    <div class="field"><label for="n">Full name</label><input id="n" name="full_name" maxlength="100" value="<?= e($n) ?>"></div>
    <div class="field"><label for="p">Password</label><input id="p" name="password" type="password" required minlength="8" autocomplete="new-password"></div>
    <button class="btn btn-primary btn-block" type="submit">Create / reset</button>
  </form>
<?php endif; ?>
</main></body></html>
