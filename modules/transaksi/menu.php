<?php
defined('APP_NAME') || exit; // tidak boleh dibuka langsung
/** Menu modul Transaksi Logistik (Anggota 3). Submenu ditambah seiring fiturnya selesai. */
return [
    ['heading' => 'Operasional', 'roles' => [ROLE_PETUGAS_GUDANG, ROLE_KEPALA_UNIT, ROLE_PETUGAS_PENGADAAN, ROLE_MANAJEMEN]],
    [
        'label'    => 'Transaksi Logistik',
        'icon'     => 'bi-arrow-left-right',
        'roles'    => [ROLE_PETUGAS_GUDANG],
        'children' => [
            ['label' => 'Barang Masuk', 'url' => 'modules/transaksi/barang-masuk.php'],
        ],
    ],
];
