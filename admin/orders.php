<?php
require __DIR__ . '/../app/bootstrap.php';
boot('admin');
$user = require_admin();
$panel = 'admin';
$fixedStore = null;
require APP_ROOT . '/app/views/orders_page.php';
