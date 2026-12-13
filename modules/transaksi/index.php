<?php
/** Halaman awal modul: arahkan sesuai role (Anggota 3). */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_PETUGAS_GUDANG, ROLE_KEPALA_UNIT, ROLE_MANAJEMEN]);
$page = ['kepala_unit' => 'permintaan.php', 'manajemen' => 'kartu-stok.php'][current_user()['role_code']] ?? 'barang-masuk.php';
redirect('modules/transaksi/' . $page);
