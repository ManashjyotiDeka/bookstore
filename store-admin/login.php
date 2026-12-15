<?php
require __DIR__ . '/../app/bootstrap.php';
boot('store_admin');

if (auth_user('store_admin')) {
    redirect('store-admin/dashboard.php');
}
$error = '';
$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = in_str($_POST, 'username', 50);
    $password = is_string($_POST['password'] ?? null) ? substr($_POST['password'], 0, 128) : '';
    $res = password_login('store_admin', $username, $password);
    if ($res['ok']) {
        redirect(safe_next(in_str($_GET, 'next', 500), 'store-admin/dashboard.php'));
    }
    $error = $res['error'];
}
$heading = 'Store admin sign in';
$sub = 'Manage your shop’s books and orders.';
$foot = 'Forgot your password? Ask the site administrator to reset it.<br><a href="' . e(url('public/index.php')) . '">← Back to the shop</a>';
require APP_ROOT . '/app/views/login_form.php';
