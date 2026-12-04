<?php
/**
 * WAJIB di-include di baris paling atas SETIAP halaman:
 *
 *   require_once __DIR__ . '/../../includes/bootstrap.php';
 *
 * File ini menyiapkan session, konfigurasi, koneksi $pdo,
 * fungsi bantu, dan fungsi autentikasi.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_name('SIMRSSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';

// Logout otomatis setelah 60 menit tidak ada aktivitas
const SESSION_TIMEOUT = 3600;
if (isset($_SESSION['user_id'], $_SESSION['last_activity']) && time() - $_SESSION['last_activity'] > SESSION_TIMEOUT) {
    logout_user();
    flash('warning', 'Sesi berakhir karena tidak ada aktivitas. Silakan login kembali.');
}
$_SESSION['last_activity'] = time();
