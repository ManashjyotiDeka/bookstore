<?php
require __DIR__ . '/../app/bootstrap.php';
boot('public');
require_method('POST');
auth_logout('customer');
flash('success', 'You have been signed out.');
redirect('public/index.php');
