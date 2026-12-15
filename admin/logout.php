<?php
require __DIR__ . '/../app/bootstrap.php';
boot('admin');
require_method('POST'); // CSRF-checked in boot()
auth_logout('admin');
flash('success', 'You have been signed out.');
redirect('admin/login.php');
