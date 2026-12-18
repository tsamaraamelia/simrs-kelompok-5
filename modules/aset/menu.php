<?php
defined('APP_NAME') || exit; // tidak boleh dibuka langsung
/** Menu modul Manajemen Aset (Anggota 5). Silakan sesuaikan nama file & role. */
return [
    ['heading' => 'Aset & Laporan', 'roles' => [ROLE_PETUGAS_IPSRS, ROLE_MANAJEMEN, ROLE_PETUGAS_GUDANG, ROLE_PETUGAS_PENGADAAN]],
    [
        'label'    => 'Manajemen Aset',
        'icon'     => 'bi-hdd-rack',
        'roles'    => [ROLE_PETUGAS_IPSRS, ROLE_MANAJEMEN],
        'children' => [
            ['label' => 'Data Aset',    'url' => 'modules/aset/index.php'],
            ['label' => 'Kategori Aset','url' => 'modules/aset/kategori.php'],
            ['label' => 'Mutasi Aset',  'url' => 'modules/aset/mutasi.php'],
            ['label' => 'Pemeliharaan', 'url' => 'modules/aset/pemeliharaan.php'],
            ['label' => 'Kalibrasi',    'url' => 'modules/aset/kalibrasi.php'],
        ],
    ],
];
