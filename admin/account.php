<?php
require __DIR__ . '/../app/bootstrap.php';
boot('admin');
$user = require_admin();
$panel = 'admin';
require APP_ROOT . '/app/views/account_page.php';
