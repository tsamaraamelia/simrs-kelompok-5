<?php
require_once __DIR__ . '/../includes/bootstrap.php';

verify_csrf();

if (is_logged_in()) {
    log_activity('logout', 'auth', 'Logout');
}
logout_user();
flash('success', 'Anda telah logout.');
redirect('auth/login.php');
