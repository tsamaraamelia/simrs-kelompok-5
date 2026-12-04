<?php
/**
 * KONEKSI DATABASE BERSAMA (milik Anggota 1)
 * ------------------------------------------------------------------
 * Satu-satunya koneksi database di proyek ini. JANGAN membuat koneksi baru
 * di modul masing-masing. Cukup pakai variabel $pdo (sudah tersedia otomatis
 * lewat includes/bootstrap.php).
 *
 * Default memakai setelan XAMPP (user root tanpa password).
 * Kalau MySQL di laptopmu berbeda, JANGAN ubah file ini. Buat file
 * config/database.local.php (tidak ikut ter-commit), isinya contoh:
 *
 *   <?php return ['pass' => 'password_mysql_kamu', 'port' => 3307];
 */

$dbConfig = [
    'host' => 'localhost',
    'port' => 3306,
    'name' => 'simrs_inventaris',
    'user' => 'root',
    'pass' => '',
];

$localConfig = __DIR__ . '/database.local.php';
if (file_exists($localConfig)) {
    $dbConfig = array_merge($dbConfig, require $localConfig);
}

try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $dbConfig['host'], $dbConfig['port'], $dbConfig['name']),
        $dbConfig['user'],
        $dbConfig['pass'],
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    exit('Koneksi database gagal. Pastikan MySQL di XAMPP sudah berjalan dan database '
        . htmlspecialchars($dbConfig['name']) . ' sudah diimport (lihat README).');
}
