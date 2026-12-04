<?php
defined('APP_NAME') || exit; // tidak boleh dibuka langsung
/** Menu modul Master Data (Anggota 2). Silakan sesuaikan nama file & role. */
return [
    ['heading' => 'Data Utama', 'roles' => [ROLE_PETUGAS_GUDANG, ROLE_PETUGAS_PENGADAAN]],
    [
        'label'    => 'Master Data',
        'icon'     => 'bi-database',
        'roles'    => [ROLE_PETUGAS_GUDANG, ROLE_PETUGAS_PENGADAAN],
        'children' => [
            ['label' => 'Barang',          'url' => 'modules/master-data/barang.php',   'roles' => [ROLE_PETUGAS_GUDANG]],
            ['label' => 'Kategori',        'url' => 'modules/master-data/kategori.php', 'roles' => [ROLE_PETUGAS_GUDANG]],
            ['label' => 'Satuan',          'url' => 'modules/master-data/satuan.php',   'roles' => [ROLE_PETUGAS_GUDANG]],
            ['label' => 'Unit & Ruangan',  'url' => 'modules/master-data/unit.php',     'roles' => [ROLE_PETUGAS_GUDANG]],
            ['label' => 'Pemasok',         'url' => 'modules/master-data/pemasok.php',  'roles' => [ROLE_PETUGAS_GUDANG, ROLE_PETUGAS_PENGADAAN]],
        ],
    ],
];
