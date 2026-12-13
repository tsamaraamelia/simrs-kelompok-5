<?php
defined('APP_NAME') || exit; // tidak boleh dibuka langsung
/** Menu modul Transaksi Logistik (Anggota 3). */
return [
    ['heading' => 'Operasional', 'roles' => [ROLE_PETUGAS_GUDANG, ROLE_KEPALA_UNIT, ROLE_PETUGAS_PENGADAAN, ROLE_MANAJEMEN]],
    [
        'label'    => 'Transaksi Logistik',
        'icon'     => 'bi-arrow-left-right',
        'roles'    => [ROLE_PETUGAS_GUDANG, ROLE_KEPALA_UNIT, ROLE_MANAJEMEN],
        'children' => [
            ['label' => 'Barang Masuk',        'url' => 'modules/transaksi/barang-masuk.php',  'roles' => [ROLE_PETUGAS_GUDANG]],
            ['label' => 'Barang Keluar',       'url' => 'modules/transaksi/barang-keluar.php', 'roles' => [ROLE_PETUGAS_GUDANG]],
            ['label' => 'Permintaan Barang',   'url' => 'modules/transaksi/permintaan.php',    'roles' => [ROLE_PETUGAS_GUDANG, ROLE_KEPALA_UNIT]],
            ['label' => 'Mutasi Antar Gudang', 'url' => 'modules/transaksi/mutasi.php',        'roles' => [ROLE_PETUGAS_GUDANG]],
            ['label' => 'Kartu Stok',          'url' => 'modules/transaksi/kartu-stok.php',    'roles' => [ROLE_PETUGAS_GUDANG, ROLE_MANAJEMEN]],
            ['label' => 'Stok Opname',         'url' => 'modules/transaksi/stok-opname.php',   'roles' => [ROLE_PETUGAS_GUDANG]],
        ],
    ],
];
