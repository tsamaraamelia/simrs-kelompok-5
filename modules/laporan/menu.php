<?php
defined('APP_NAME') || exit; // tidak boleh dibuka langsung
/** Menu modul Laporan (Anggota 5). Silakan sesuaikan nama file & role. */
return [
    [
        'label' => 'Laporan',
        'icon'  => 'bi-file-earmark-bar-graph',
        'url'   => 'modules/laporan/index.php',
        'roles' => [ROLE_MANAJEMEN, ROLE_PETUGAS_GUDANG, ROLE_PETUGAS_PENGADAAN, ROLE_PETUGAS_IPSRS],
    ],
];
