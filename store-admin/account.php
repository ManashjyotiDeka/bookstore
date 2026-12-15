<?php
require __DIR__ . '/../app/bootstrap.php';
boot('store_admin');
$user = require_store_admin();
$panel = 'store_admin';
require APP_ROOT . '/app/views/account_page.php';
