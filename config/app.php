<?php
/**
 * KONFIGURASI APLIKASI (milik Anggota 1)
 */

const APP_NAME     = 'SIMRS Inventaris';
const HOSPITAL_NAME = 'RS Pelita Kasih';   // dipakai juga untuk kop laporan (Anggota 5)
date_default_timezone_set('Asia/Jakarta');

/*
 * Kode role. Pakai konstanta ini, jangan menulis string role sendiri-sendiri.
 * Isinya harus sama dengan kolom roles.code di database.
 */
const ROLE_ADMIN             = 'admin';
const ROLE_PETUGAS_GUDANG    = 'petugas_gudang';
const ROLE_KEPALA_UNIT       = 'kepala_unit';
const ROLE_PETUGAS_PENGADAAN = 'petugas_pengadaan';
const ROLE_PETUGAS_IPSRS     = 'petugas_ipsrs';
const ROLE_MANAJEMEN         = 'manajemen';

/*
 * BASE_URL dihitung otomatis dari lokasi folder di htdocs,
 * misal C:\xampp\htdocs\simrs-inventaris  ->  /simrs-inventaris
 * Kalau tidak cocok, buat config/app.local.php berisi:
 *   <?php return ['base_url' => '/nama-folder-kamu'];
 */
$appLocal = file_exists(__DIR__ . '/app.local.php') ? require __DIR__ . '/app.local.php' : [];

if (isset($appLocal['base_url'])) {
    define('BASE_URL', rtrim($appLocal['base_url'], '/'));
} else {
    $projectRoot = str_replace('\\', '/', (string) realpath(__DIR__ . '/..'));
    $docRoot     = str_replace('\\', '/', (string) realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $base        = ($docRoot !== '' && stripos($projectRoot, $docRoot) === 0)
        ? substr($projectRoot, strlen($docRoot))
        : '';
    define('BASE_URL', rtrim($base, '/'));
}

/*
 * Urutan modul di sidebar. Setiap modul punya file menu.php sendiri,
 * jadi anggota tidak perlu mengedit sidebar bersama.
 */
const MODULE_ORDER = ['dashboard', 'master-data', 'gudang', 'transaksi', 'pengadaan', 'aset', 'laporan', 'users'];
