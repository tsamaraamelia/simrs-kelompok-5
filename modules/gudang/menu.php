<?php
defined('APP_NAME') || exit; // tidak boleh dibuka langsung
/** Menu modul Manajemen Gudang (Anggota 2). */
return [
    [
        'label'    => 'Gudang & Stok',
        'icon'     => 'bi-buildings',
        'roles'    => [ROLE_PETUGAS_GUDANG, ROLE_MANAJEMEN],
        'children' => [
            ['label' => 'Data Gudang',     'url' => 'modules/gudang/index.php'],
            ['label' => 'Stok per Gudang', 'url' => 'modules/gudang/stok.php'],
            ['label' => 'Riwayat Stok',    'url' => 'modules/gudang/riwayat-stok.php'],
        ],
    ],
];
