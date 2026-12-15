<?php
require __DIR__ . '/../app/bootstrap.php';
boot('store_admin');
require_method('POST'); // CSRF-checked in boot()
auth_logout('store_admin');
flash('success', 'You have been signed out.');
redirect('store-admin/login.php');
