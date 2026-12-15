<?php
require __DIR__ . '/../app/bootstrap.php';
boot('store_admin');
$user = require_store_admin();
$panel = 'store_admin';
$fixedStore = (int) $user['store_id'];
require APP_ROOT . '/app/views/order_view_page.php';
