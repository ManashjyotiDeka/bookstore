<?php
require __DIR__ . '/../app/bootstrap.php';
boot('admin');
$user = require_admin();
$panel = 'admin';
$fixedStore = null;
require APP_ROOT . '/app/views/book_form_page.php';
