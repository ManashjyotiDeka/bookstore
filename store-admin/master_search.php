<?php
require __DIR__ . '/../app/bootstrap.php';
boot('store_admin', ['track' => false]);
$user = require_store_admin();
$panel = 'store_admin';
$fixedStore = (int) $user['store_id'];
require APP_ROOT . '/app/views/master_search_api.php';
