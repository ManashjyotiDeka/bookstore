<?php
// v1 URL kept for old links/bookmarks. Order pages now need their private token.
require __DIR__ . '/../app/bootstrap.php';
boot('public');
$id = in_int($_GET, 'orderid');
$tok = $id ? q_val('SELECT access_token FROM orders WHERE id = ?', [$id]) : null;
if ($tok && in_array($tok, $_SESSION['my_orders'] ?? [], true)) {
    redirect(url('public/order.php', ['t' => $tok]));
}
redirect(auth_user('customer') ? 'public/account.php' : 'public/login.php?next=' . rawurlencode(url('public/account.php')));
