<?php
require_once __DIR__ . '/includes/bootstrap.php';

redirect(is_logged_in() ? 'modules/dashboard/index.php' : 'auth/login.php');
