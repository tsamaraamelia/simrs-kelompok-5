<?php
defined('APP_NAME') || exit; // tidak boleh dibuka langsung
/** Menu modul Pengadaan & Pembelian (Anggota 4). Silakan sesuaikan nama file & role. */
return [
    [
        'label'    => 'Pengadaan',
        'icon'     => 'bi-cart3',
        'roles'    => [ROLE_PETUGAS_PENGADAAN, ROLE_MANAJEMEN, ROLE_PETUGAS_GUDANG],
        'children' => [
            ['label' => 'Purchase Request',     'url' => 'modules/pengadaan/pr.php',         'roles' => [ROLE_PETUGAS_PENGADAAN, ROLE_MANAJEMEN]],
            ['label' => 'Purchase Order',       'url' => 'modules/pengadaan/po.php',         'roles' => [ROLE_PETUGAS_PENGADAAN, ROLE_MANAJEMEN]],
            ['label' => 'Penerimaan Pembelian', 'url' => 'modules/pengadaan/penerimaan.php', 'roles' => [ROLE_PETUGAS_PENGADAAN, ROLE_PETUGAS_GUDANG]],
            ['label' => 'Retur Pembelian',      'url' => 'modules/pengadaan/retur.php',      'roles' => [ROLE_PETUGAS_PENGADAAN]],
            ['label' => 'Riwayat Pengadaan',    'url' => 'modules/pengadaan/riwayat.php',    'roles' => [ROLE_PETUGAS_PENGADAAN, ROLE_MANAJEMEN]],
        ],
    ],
];
