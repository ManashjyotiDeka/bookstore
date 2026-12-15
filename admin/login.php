<?php
require __DIR__ . '/../app/bootstrap.php';
boot('admin');

if (auth_user('admin')) {
    redirect('admin/dashboard.php');
}
$error = '';
$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = in_str($_POST, 'username', 50);
    $password = is_string($_POST['password'] ?? null) ? substr($_POST['password'], 0, 128) : '';
    $res = password_login('admin', $username, $password);
    if ($res['ok']) {
        redirect(safe_next(in_str($_GET, 'next', 500), 'admin/dashboard.php'));
    }
    $error = $res['error'];
}
$heading = 'Super admin sign in';
$sub = 'Manage every store, product, order and log.';
$foot = 'Store owner? <a href="' . e(url('store-admin/login.php')) . '">Store admin sign in</a>';
require APP_ROOT . '/app/views/login_form.php';
