<?php
require __DIR__ . '/../app/bootstrap.php';
boot('admin', ['track' => false]);
$user = require_admin();
$panel = 'admin';
$fixedStore = null;
require APP_ROOT . '/app/views/master_search_api.php';
